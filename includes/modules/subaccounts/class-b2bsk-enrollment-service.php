<?php
/**
 * Parent-account child enrollment service.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Subaccounts
 */

namespace B2BSalesKit\Modules\Subaccounts;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates public enrollment, parent controls, and registration linking.
 */
class B2BSK_Enrollment_Service {

	/**
	 * Whether the current render is the controlled enrollment form.
	 *
	 * @var bool
	 */
	private $rendering_enrollment_form = false;

	/**
	 * Enrollment session lifetime.
	 *
	 * @var int
	 */
	const SESSION_TTL = 1800;

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public function init() {
		B2BSK_Enrollment_Repository::ensure_tables();
		$this->ensure_registration_page();
		if ( ! wp_next_scheduled( 'b2bsk_enrollment_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'b2bsk_enrollment_cleanup' );
		}
		add_shortcode( 'b2bsk_child_registration', array( $this, 'render_registration_shortcode' ) );
		add_action( 'template_redirect', array( $this, 'capture_public_token' ), 1 );
		add_action( 'send_headers', array( $this, 'send_enrollment_headers' ), 1 );
		add_filter( 'b2bsk_registration_form_context', array( $this, 'registration_form_context' ), 10, 2 );
		add_filter( 'b2bsk_registration_enrollment_claim', array( $this, 'claim_registration' ), 10, 2 );
		add_filter( 'b2bsk_registration_enrollment_complete', array( $this, 'complete_registration' ), 10, 4 );
		add_filter( 'b2bsk_registration_enrollment_release', array( $this, 'release_registration' ), 10, 2 );
		// Run after role-specific handlers so enrollment entitlement metadata wins.
		add_action( 'b2bsk_role_registration_complete', array( $this, 'finalize_registration' ), 999, 2 );
		add_action( 'b2bsk_child_account_needs_parent_approval', array( $this, 'send_pending_notification' ), 10, 3 );
		add_action( 'b2bsk_child_account_approved', array( $this, 'send_decision_notification' ), 10, 2 );
		add_action( 'b2bsk_child_account_rejected', array( $this, 'send_decision_notification' ), 10, 2 );
		add_action( 'delete_user', array( $this, 'revoke_deleted_parent_enrollments' ), 10, 1 );
		add_action( 'b2bsk_enrollment_cleanup', array( $this, 'cleanup_expired' ) );
		add_action( 'b2bsk_user_assigned_to_group', array( $this, 'sync_parent_group_snapshot' ), 20, 3 );

		add_action( 'wp_ajax_b2bsk_create_enrollment', array( $this, 'ajax_create_enrollment' ) );
		add_action( 'wp_ajax_b2bsk_revoke_enrollment', array( $this, 'ajax_revoke_enrollment' ) );
		add_action( 'wp_ajax_b2bsk_approve_child_account', array( $this, 'ajax_approve_child_account' ) );
		add_action( 'wp_ajax_b2bsk_reject_child_account', array( $this, 'ajax_reject_child_account' ) );
	}

	/**
	 * Get enrollment settings with safe defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$defaults = array(
			'enrollment_enabled'                    => 'yes',
			'enrollment_reusable_codes_enabled'     => 'no',
			'enrollment_default_expiry'              => 7,
			'enrollment_max_expiry'                  => 30,
			'enrollment_default_max_redemptions'     => 10,
			'enrollment_max_active_children_per_parent' => 100,
			'enrollment_max_pending_children_per_parent' => 25,
			'enrollment_max_active_invites_per_parent'  => 20,
			'enrollment_require_parent_approval'     => 'yes',
			'enrollment_allow_auto_approval'         => 'no',
			'enrollment_rate_limit'                  => 30,
			'enrollment_registration_page_url'       => '',
		);
		$settings = get_option( 'b2bsk_registration_settings', array() );
		return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
	}

	/**
	 * Create a default registration page for existing installations that did
	 * not receive the activation-time page migration.
	 *
	 * @return void
	 */
	private function ensure_registration_page() {
		$settings = get_option( 'b2bsk_registration_settings', array() );
		if ( ! empty( $settings['enrollment_registration_page_url'] ) ) {
			return;
		}
		$page = get_page_by_path( 'child-registration' );
		$created = false;
		if ( ! $page ) {
			$page_id = wp_insert_post( array(
				'post_title'   => __( 'Child Registration', 'b2b-sales-kit' ),
				'post_name'    => 'child-registration',
				'post_content' => '[b2bsk_child_registration]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			) );
			if ( ! is_wp_error( $page_id ) && $page_id ) {
				$page = get_post( $page_id );
				$created = true;
			}
		}
		if ( $page ) {
			$settings['enrollment_registration_page_url'] = get_permalink( $page );
			update_option( 'b2bsk_registration_settings', $settings );
			if ( $created ) {
				update_option( 'b2bsk_enrollment_default_page_id', absint( $page->ID ), false );
			}
		}
	}

	/**
	 * Determine whether enrollment is available.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$settings = $this->get_settings();
		return 'yes' === $settings['enrollment_enabled'];
	}

	/**
	 * Send privacy and cache headers for enrollment requests.
	 *
	 * @return void
	 */
	public function send_enrollment_headers() {
		if ( empty( $_COOKIE['b2bsk_enrollment_session'] ) && ! isset( $_GET['invite'] ) && ! isset( $_GET['code'] ) ) {
			return;
		}
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer', true );
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
		}
	}

	/**
	 * Capture an invite/code from a public URL and replace it with a clean URL.
	 *
	 * @return void
	 */
	public function capture_public_token() {
		if ( ! $this->is_enabled() || is_user_logged_in() && ! empty( $_POST['b2bsk_register'] ) ) {
			return;
		}

		$raw_token = '';
		if ( isset( $_GET['invite'] ) ) {
			$raw_token = sanitize_text_field( wp_unslash( $_GET['invite'] ) );
		} elseif ( isset( $_GET['code'] ) ) {
			$raw_token = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		}

		if ( ! $raw_token ) {
			return;
		}

		if ( ! $this->rate_limit( 'token:' . $this->client_ip_hash(), (int) $this->get_settings()['enrollment_rate_limit'], HOUR_IN_SECONDS ) ) {
			return;
		}

		$enrollment = B2BSK_Enrollment_Repository::find_by_token( $raw_token );
		if ( ! $enrollment || ! $this->enrollment_is_usable( $enrollment ) ) {
			return;
		}

		$role_id = absint( $enrollment->registration_role_id );
		if ( ! $role_id ) {
			$role_id = $this->get_first_published_role_id();
		}
		$session_id = B2BSK_Enrollment_Repository::generate_claim_id();
		set_transient( $this->session_key( $session_id ), array(
			'enrollment_id'          => absint( $enrollment->id ),
			'registration_role_id'   => $role_id,
			'issued_at'              => time(),
		), self::SESSION_TTL );
		$this->set_session_cookie( $session_id );

		$clean_url = remove_query_arg( array( 'invite', 'code' ) );
		if ( ! headers_sent() ) {
			wp_safe_redirect( $clean_url );
			exit;
		}
	}

	/**
	 * Render the public child registration shortcode.
	 *
	 * Place `[b2bsk_child_registration]` on the page configured as the
	 * enrollment registration page.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_registration_shortcode( $atts ) {
		if ( ! $this->is_enabled() ) {
			return '<p class="b2bsk-enrollment-error">' . esc_html__( 'Child enrollment is currently unavailable.', 'b2b-sales-kit' ) . '</p>';
		}

		$session = $this->get_session();
		if ( ! $session ) {
			return $this->render_code_entry();
		}

		$enrollment = B2BSK_Enrollment_Repository::find_active( $session['enrollment_id'] );
		if ( ! $enrollment || ! $this->enrollment_is_usable( $enrollment ) ) {
			return '<p class="b2bsk-enrollment-error">' . esc_html__( 'This enrollment link is no longer available.', 'b2b-sales-kit' ) . '</p>';
		}

		$role_id = absint( $session['registration_role_id'] ?? $enrollment->registration_role_id );
		if ( ! $role_id ) {
			$role_id = $this->get_first_published_role_id();
			$this->remember_session_role( $role_id );
		}

		if ( ! $role_id || 'b2bsk_reg_role' !== get_post_type( $role_id ) || 'publish' !== get_post_status( $role_id ) ) {
			return '<p class="b2bsk-enrollment-error">' . esc_html__( 'No registration role is available for this enrollment.', 'b2b-sales-kit' ) . '</p>';
		}

		$parent = get_user_by( 'id', absint( $enrollment->parent_user_id ) );
		$label  = $parent ? $parent->display_name : __( 'your business partner', 'b2b-sales-kit' );

		ob_start();
		?>
		<div class="b2bsk-child-enrollment" data-enrollment-id="<?php echo esc_attr( $enrollment->id ); ?>">
			<div class="b2bsk-enrollment-intro">
				<h2><?php esc_html_e( 'Create your business account', 'b2b-sales-kit' ); ?></h2>
				<p><?php echo esc_html( sprintf( __( 'You are registering through %s.', 'b2b-sales-kit' ), $label ) ); ?></p>
				<?php if ( ! empty( $enrollment->requires_approval ) || 'yes' === $this->get_settings()['enrollment_require_parent_approval'] ) : ?>
					<p class="description"><?php esc_html_e( 'Your account may require approval before parent-account pricing and access are enabled.', 'b2b-sales-kit' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			$this->rendering_enrollment_form = true;
			echo do_shortcode( '[b2bsk_role_registration role_id="' . absint( $role_id ) . '" show_role_info="true"]' );
			$this->rendering_enrollment_form = false;
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a code-entry fallback for reusable codes.
	 *
	 * @return string
	 */
	private function render_code_entry() {
		ob_start();
		?>
		<div class="b2bsk-enrollment-code-entry">
			<h2><?php esc_html_e( 'Enter your enrollment code', 'b2b-sales-kit' ); ?></h2>
			<form method="get">
				<input type="hidden" name="b2bsk_child_registration" value="1">
				<label for="b2bsk-enrollment-code"><?php esc_html_e( 'Enrollment code', 'b2b-sales-kit' ); ?></label>
				<input type="text" id="b2bsk-enrollment-code" name="code" required autocomplete="off" maxlength="128">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'b2b-sales-kit' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'Use the complete link or code provided by your parent account.', 'b2b-sales-kit' ); ?></p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Add enrollment fields to existing role registration forms.
	 *
	 * @param array $context Existing context.
	 * @param int   $role_id Registration role ID.
	 * @return array
	 */
	public function registration_form_context( $context, $role_id ) {
		if ( ! $this->rendering_enrollment_form ) {
			return $context;
		}
		$session = $this->get_session();
		if ( ! $session ) {
			return $context;
		}
		$enrollment = B2BSK_Enrollment_Repository::find_active( $session['enrollment_id'] );
		if ( ! $enrollment || ! $this->enrollment_is_usable( $enrollment ) || absint( $enrollment->registration_role_id ) && absint( $enrollment->registration_role_id ) !== absint( $role_id ) ) {
			return $context;
		}
		$context['enrollment'] = true;
		return $context;
	}

	/**
	 * Reserve an enrollment slot before WordPress creates the new user.
	 *
	 * @param mixed $claim Existing claim.
	 * @param array $data Registration data.
	 * @return mixed
	 */
	public function claim_registration( $claim, $data ) {
		// The server-side enrollment session is authoritative. Do not allow a
		// browser to remove a hidden field and silently bypass the parent link.
		$session = $this->get_session();
		if ( ! $session ) {
			// Ordinary public registrations (no enrollment session and no
			// enrollment form flag) are not enrollment signups: leave them alone.
			if ( empty( $data['enrollment'] ) ) {
				return $claim;
			}
			return new \WP_Error( 'enrollment_session_missing', __( 'Your enrollment session has expired. Please reopen the invitation link.', 'b2b-sales-kit' ) );
		}
		$enrollment = B2BSK_Enrollment_Repository::find_active( $session['enrollment_id'] );
		if ( ! $enrollment || ! $this->enrollment_is_usable( $enrollment ) ) {
			return new \WP_Error( 'enrollment_unavailable', __( 'This enrollment is no longer available.', 'b2b-sales-kit' ) );
		}

		$submitted_role_id = absint( $data['role_id'] );
		$effective_role_id = absint( $session['registration_role_id'] ?? $enrollment->registration_role_id );
		if ( ! $effective_role_id ) {
			$effective_role_id = $this->get_first_published_role_id();
		}
		$submitted_role    = $submitted_role_id ? get_post( $submitted_role_id ) : false;
		if ( ! $submitted_role || 'b2bsk_reg_role' !== $submitted_role->post_type || 'publish' !== $submitted_role->post_status || ! $effective_role_id || $effective_role_id !== $submitted_role_id ) {
			return new \WP_Error( 'enrollment_role_invalid', __( 'This registration role is not available through the enrollment.', 'b2b-sales-kit' ) );
		}
		if ( absint( $enrollment->registration_role_id ) && absint( $enrollment->registration_role_id ) !== $submitted_role_id ) {
			return new \WP_Error( 'enrollment_role_mismatch', __( 'This registration role is not available through the enrollment.', 'b2b-sales-kit' ) );
		}
		if ( ! B2BSK_Enrollment_Repository::email_allowed( $enrollment, $data['email'] ) ) {
			return new \WP_Error( 'enrollment_email_not_allowed', __( 'This email address is not allowed for the enrollment.', 'b2b-sales-kit' ) );
		}
		$ip_hash = $this->client_ip_hash();
		if ( ! $this->rate_limit( 'registration:' . $ip_hash, (int) $this->get_settings()['enrollment_rate_limit'], HOUR_IN_SECONDS ) ) {
			return new \WP_Error( 'enrollment_rate_limited', __( 'Too many registration attempts. Please try again later.', 'b2b-sales-kit' ) );
		}

		$reservation = $this->reserve_with_parent_limits( $enrollment, $data['email'], $ip_hash );
		if ( is_wp_error( $reservation ) ) {
			return $reservation;
		}

		$reservation['parent_user_id'] = absint( $enrollment->parent_user_id );
		$reservation['requires_approval'] = ( ! empty( $enrollment->requires_approval ) || 'yes' === $this->get_settings()['enrollment_require_parent_approval'] );
		$reservation['role_id'] = absint( $data['role_id'] );
		return $reservation;
	}

	/**
	 * Complete the parent link after user creation.
	 *
	 * @param mixed $result Existing result.
	 * @param array $claim Reservation data.
	 * @param int   $user_id New user ID.
	 * @param array $data Registration data.
	 * @return mixed
	 */
	public function complete_registration( $result, $claim, $user_id, $data ) {
		if ( empty( $claim ) || ! is_array( $claim ) ) {
			return $result;
		}
		if ( ! B2BSK_Enrollment_Repository::complete( $claim['claim_id'], $user_id ) ) {
			B2BSK_Enrollment_Repository::release( $claim['claim_id'] );
			return new \WP_Error( 'enrollment_completion_failed', __( 'The enrollment could not be completed. Please try again.', 'b2b-sales-kit' ) );
		}

		update_user_meta( $user_id, '_b2bsk_account_type', 'subaccount' );
		update_user_meta( $user_id, '_b2bsk_parent_account_id', absint( $claim['parent_user_id'] ) );
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		$parent_group_id = B2BSK_Helper::get_user_group( absint( $claim['parent_user_id'] ) );
		if ( $parent_group_id && 'b2c' !== $parent_group_id ) {
			update_user_meta( $user_id, '_b2bsk_group_id', absint( $parent_group_id ) );
			update_user_meta( $user_id, '_b2bsk_customergroup', absint( $parent_group_id ) );
		}
		update_user_meta( $user_id, '_b2bsk_enrollment_id', absint( $claim['enrollment_id'] ) );
		update_user_meta( $user_id, '_b2bsk_account_approved', $claim['requires_approval'] ? 'pending' : 'yes' );
		$this->clear_session_cookie();
		return $result;
	}

	/**
	 * Release a reservation when user creation fails.
	 *
	 * @param mixed $result Existing filter result.
	 * @param array $claim Reservation data.
	 * @return mixed
	 */
	public function release_registration( $result, $claim ) {
		if ( is_array( $claim ) && ! empty( $claim['claim_id'] ) ) {
			B2BSK_Enrollment_Repository::release( $claim['claim_id'] );
		}
		return $result;
	}

	/**
	 * Re-assert enrollment approval after role-specific registration processing.
	 *
	 * @param int $user_id User ID.
	 * @param int $role_id Role ID.
	 * @return void
	 */
	public function finalize_registration( $user_id, $role_id ) {
		$enrollment_id = absint( get_user_meta( $user_id, '_b2bsk_enrollment_id', true ) );
		if ( ! $enrollment_id ) {
			return;
		}
		$enrollment = B2BSK_Enrollment_Repository::find_active( $enrollment_id );
		if ( ! $enrollment ) {
			// A completed enrollment may be exhausted after this registration.
			global $wpdb;
			$enrollment = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . B2BSK_Enrollment_Repository::enrollments_table() . ' WHERE id = %d LIMIT 1', $enrollment_id ) );
		}
		if ( ! $enrollment ) {
			return;
		}
		$requires_approval = ! empty( $enrollment->requires_approval ) || 'yes' === $this->get_settings()['enrollment_require_parent_approval'];
		$parent_group_id   = B2BSK_Helper::get_user_group( absint( $enrollment->parent_user_id ) );
		// Re-assert the enrollment-owned commercial identity after all role
		// handlers have completed.
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		if ( $parent_group_id && 'b2c' !== $parent_group_id ) {
			update_user_meta( $user_id, '_b2bsk_group_id', absint( $parent_group_id ) );
			update_user_meta( $user_id, '_b2bsk_customergroup', absint( $parent_group_id ) );
		} else {
			delete_user_meta( $user_id, '_b2bsk_group_id' );
			delete_user_meta( $user_id, '_b2bsk_customergroup' );
		}
		update_user_meta( $user_id, '_b2bsk_account_approved', $requires_approval ? 'pending' : 'yes' );

		// Keep enrolled children compatible with the legacy subaccount
		// permission model. Parents can refine these values later.
		$permission_defaults = array(
			'buy'          => 'yes',
			'buy_approval' => 'no',
			'view_orders'  => 'no',
			'view_offers'  => 'no',
			'view_lists'   => 'no',
		);
		foreach ( $permission_defaults as $permission => $default ) {
			if ( '' === get_user_meta( $user_id, '_b2bsk_account_permission_' . $permission, true ) ) {
				update_user_meta( $user_id, '_b2bsk_account_permission_' . $permission, $default );
			}
		}

		do_action( 'b2bsk_child_account_linked', $user_id, absint( $enrollment->parent_user_id ), $enrollment_id );
		if ( $requires_approval ) {
			do_action( 'b2bsk_child_account_needs_parent_approval', $user_id, absint( $enrollment->parent_user_id ), $enrollment_id );
			do_action( 'b2bsk_user_needs_approval', $user_id, absint( $role_id ) );
		} else {
			do_action( 'b2bsk_child_account_approved', $user_id, absint( $enrollment->parent_user_id ) );
			do_action( 'b2bsk_user_approved', $user_id );
		}
		B2BSK_Helper::clear_user_spent_cache( $user_id );
		B2BSK_Helper::clear_plugin_transients();
	}

	/**
	 * Keep the child group snapshot aligned for legacy/admin reporting paths.
	 * Runtime entitlement resolution still uses the parent dynamically.
	 *
	 * @param int      $user_id User assigned to a group.
	 * @param int      $group_id New group ID.
	 * @param int|false $old_group_id Previous group ID.
	 * @return void
	 */
	public function sync_parent_group_snapshot( $user_id, $group_id, $old_group_id = false ) {
		$children = B2BSK_Helper::get_account_children( $user_id, array( 'fields' => 'ID', 'number' => 10000 ) );
		foreach ( $children as $child_id ) {
			if ( $group_id ) {
				update_user_meta( $child_id, '_b2bsk_group_id', absint( $group_id ) );
				update_user_meta( $child_id, '_b2bsk_customergroup', absint( $group_id ) );
			} else {
				delete_user_meta( $child_id, '_b2bsk_group_id' );
				delete_user_meta( $child_id, '_b2bsk_customergroup' );
			}
		}
	}

	/**
	 * Expire old enrollments and release abandoned claims.
	 *
	 * @return void
	 */
	public function cleanup_expired() {
		B2BSK_Enrollment_Repository::cleanup_expired();
	}

	/**
	 * Revoke enrollments when their parent user is deleted.
	 *
	 * @param int $user_id Deleted user ID.
	 * @return void
	 */
	public function revoke_deleted_parent_enrollments( $user_id ) {
		B2BSK_Enrollment_Repository::revoke_for_parent( absint( $user_id ) );
		B2BSK_Helper::clear_plugin_transients();
	}

	/**
	 * Notify a parent that a child account needs approval.
	 *
	 * @param int $child_id Child user ID.
	 * @param int $parent_id Parent user ID.
	 * @param int $enrollment_id Enrollment ID.
	 * @return void
	 */
	public function send_pending_notification( $child_id, $parent_id, $enrollment_id ) {
		$parent = get_user_by( 'id', absint( $parent_id ) );
		$child  = get_user_by( 'id', absint( $child_id ) );
		if ( ! $parent || ! $child ) {
			return;
		}
		$subject = sprintf( __( '[%s] New child account awaiting approval', 'b2b-sales-kit' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$message = sprintf( __( "A new child account (%s) registered through your enrollment link and is awaiting approval.\n\nPlease review it in My Account > Subaccounts.", 'b2b-sales-kit' ), $child->user_email );
		wp_mail( $parent->user_email, $subject, $message );
	}

	/**
	 * Notify a child when the parent decides.
	 *
	 * @param int $child_id Child user ID.
	 * @param int $parent_id Parent user ID.
	 * @return void
	 */
	public function send_decision_notification( $child_id, $parent_id ) {
		$child = get_user_by( 'id', absint( $child_id ) );
		if ( ! $child ) {
			return;
		}
		$approved = 'yes' === get_user_meta( $child_id, '_b2bsk_account_approved', true );
		$subject = sprintf( __( '[%s] Child account status updated', 'b2b-sales-kit' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$message = $approved ? __( 'Your child business account has been approved. You may now sign in and use the parent account’s enabled pricing and access.', 'b2b-sales-kit' ) : __( 'Your child business account was not approved. Please contact the parent account for more information.', 'b2b-sales-kit' );
		wp_mail( $child->user_email, $subject, $message );
	}

	/**
	 * Create enrollment via parent AJAX.
	 *
	 * @return void
	 */
	public function ajax_create_enrollment() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );
		if ( ! $this->is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Child enrollment is currently disabled.', 'b2b-sales-kit' ) ), 403 );
		}
		$parent_id = get_current_user_id();
		if ( ! $this->parent_is_eligible( $parent_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Only eligible main B2B accounts can create enrollments.', 'b2b-sales-kit' ) ), 403 );
		}

		$settings = $this->get_settings();
		$mode = ( isset( $_POST['mode'] ) && 'reusable' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ) ? 'reusable' : 'single';
		if ( 'reusable' === $mode && 'yes' !== $settings['enrollment_reusable_codes_enabled'] ) {
			wp_send_json_error( array( 'message' => __( 'Reusable enrollment codes are disabled.', 'b2b-sales-kit' ) ), 403 );
		}

		$days = max( 1, absint( $_POST['expiry_days'] ?? $settings['enrollment_default_expiry'] ) );
		$days = min( $days, max( 1, absint( $settings['enrollment_max_expiry'] ) ) );
		$max_redemptions = ( 'single' === $mode ) ? 1 : min( 10000, max( 1, absint( $_POST['max_redemptions'] ?? $settings['enrollment_default_max_redemptions'] ) ) );
		$max_pending_children = absint( $_POST['max_pending_children'] ?? $settings['enrollment_max_pending_children_per_parent'] );
		if ( $max_pending_children > 0 ) {
			$max_pending_children = min( $max_pending_children, max( 1, absint( $settings['enrollment_max_pending_children_per_parent'] ) ) );
		}
		$target_email = sanitize_email( wp_unslash( $_POST['target_email'] ?? '' ) );
		if ( ! empty( $_POST['target_email'] ) && ! is_email( $target_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid target email address or leave it blank.', 'b2b-sales-kit' ) ) );
		}
		$role_id = absint( $_POST['registration_role_id'] ?? 0 );
		if ( $role_id && ( 'b2bsk_reg_role' !== get_post_type( $role_id ) || 'publish' !== get_post_status( $role_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid registration role.', 'b2b-sales-kit' ) ) );
		}

		$requires_approval = 'yes' === $settings['enrollment_require_parent_approval'];
		if ( 'yes' === $settings['enrollment_allow_auto_approval'] && ! empty( $_POST['requires_approval'] ) ) {
			$requires_approval = 'yes' === sanitize_text_field( wp_unslash( $_POST['requires_approval'] ) );
		}

		$result = $this->create_enrollment_with_parent_limits(
			$parent_id,
			$settings,
			array(
				'parent_user_id'       => $parent_id,
				'created_by'           => $parent_id,
				'mode'                 => $mode,
				'label'                => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
				'target_email'         => $target_email,
				'allowed_domains'      => sanitize_text_field( wp_unslash( $_POST['allowed_domains'] ?? '' ) ),
				'registration_role_id' => $role_id,
				'requires_approval'    => $requires_approval,
				'max_redemptions'      => $max_redemptions,
				'max_pending_children' => $max_pending_children,
				'expires_at'           => gmdate( 'Y-m-d H:i:s', time() + ( $days * DAY_IN_SECONDS ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$url = add_query_arg( 'invite', rawurlencode( $result['raw_token'] ), $this->registration_url() );
		wp_send_json_success( array(
			'message' => __( 'Enrollment created. Copy this link now; the raw token is not stored and cannot be recovered later.', 'b2b-sales-kit' ),
			'url'     => esc_url_raw( $url ),
			'id'      => $result['id'],
		) );
	}

	/**
	 * Approve a directly-owned child account.
	 *
	 * @return void
	 */
	public function ajax_approve_child_account() {
		$this->handle_child_approval( 'yes' );
	}

	/**
	 * Reject a directly-owned child account.
	 *
	 * @return void
	 */
	public function ajax_reject_child_account() {
		$this->handle_child_approval( 'no' );
	}

	/**
	 * Update a child approval state after ownership validation.
	 *
	 * @param string $status Approval status.
	 * @return void
	 */
	private function handle_child_approval( $status ) {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );
		$parent_id = get_current_user_id();
		$child_id  = absint( $_POST['child_id'] ?? 0 );
		if ( ! $this->parent_is_eligible( $parent_id ) || ! $child_id || absint( get_user_meta( $child_id, '_b2bsk_parent_account_id', true ) ) !== absint( $parent_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You can only manage your own child accounts.', 'b2b-sales-kit' ) ), 403 );
		}
		update_user_meta( $child_id, '_b2bsk_account_approved', $status );
		do_action( 'yes' === $status ? 'b2bsk_child_account_approved' : 'b2bsk_child_account_rejected', $child_id, $parent_id );
		do_action( 'yes' === $status ? 'b2bsk_user_approved' : 'b2bsk_user_rejected', $child_id );
		B2BSK_Helper::clear_plugin_transients();
		wp_send_json_success( array( 'message' => 'yes' === $status ? __( 'Child account approved.', 'b2b-sales-kit' ) : __( 'Child account rejected.', 'b2b-sales-kit' ) ) );
	}

	/**
	 * Revoke an enrollment via parent AJAX.
	 *
	 * @return void
	 */
	public function ajax_revoke_enrollment() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );
		$parent_id = get_current_user_id();
		if ( ! $this->parent_is_eligible( $parent_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ), 403 );
		}
		$id = absint( $_POST['enrollment_id'] ?? 0 );
		if ( ! B2BSK_Enrollment_Repository::revoke( $id, $parent_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Enrollment could not be revoked.', 'b2b-sales-kit' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'Enrollment revoked.', 'b2b-sales-kit' ) ) );
	}

	/**
	 * Render parent enrollment controls and records.
	 *
	 * @param int $parent_id Parent user ID.
	 * @return void
	 */
	public function render_parent_controls( $parent_id ) {
		if ( ! $this->is_enabled() || ! $this->parent_is_eligible( $parent_id ) ) {
			return;
		}
		$settings = $this->get_settings();
		$roles = get_posts( array(
			'post_type'      => 'b2bsk_reg_role',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		$records = B2BSK_Enrollment_Repository::get_for_parent( $parent_id );
		?>
		<section class="b2bsk-enrollment-management">
			<h3><?php esc_html_e( 'Invite Child Stores', 'b2b-sales-kit' ); ?></h3>
			<p><?php esc_html_e( 'Create a secure registration link for a store or buyer. Single-use invites are recommended; reusable codes are optional and capped.', 'b2b-sales-kit' ); ?></p>
			<form id="b2bsk-enrollment-form" class="b2bsk-enrollment-form">
				<?php wp_nonce_field( 'b2bsk_subaccounts', 'nonce' ); ?>
				<p><label><?php esc_html_e( 'Label', 'b2b-sales-kit' ); ?><br><input type="text" name="label" maxlength="190" placeholder="<?php esc_attr_e( 'Store onboarding', 'b2b-sales-kit' ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Enrollment type', 'b2b-sales-kit' ); ?><br><select name="mode"><option value="single"><?php esc_html_e( 'Single-use invite', 'b2b-sales-kit' ); ?></option><?php if ( 'yes' === $settings['enrollment_reusable_codes_enabled'] ) : ?><option value="reusable"><?php esc_html_e( 'Reusable capped code', 'b2b-sales-kit' ); ?></option><?php endif; ?></select></label></p>
				<p><label><?php esc_html_e( 'Target email (optional)', 'b2b-sales-kit' ); ?><br><input type="email" name="target_email"></label></p>
				<p><label><?php esc_html_e( 'Allowed email domains (optional)', 'b2b-sales-kit' ); ?><br><input type="text" name="allowed_domains" placeholder="example.com, partner.org"></label></p>
				<p><label><?php esc_html_e( 'Expires in days', 'b2b-sales-kit' ); ?><br><input type="number" name="expiry_days" min="1" max="<?php echo esc_attr( absint( $settings['enrollment_max_expiry'] ) ); ?>" value="<?php echo esc_attr( absint( $settings['enrollment_default_expiry'] ) ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Maximum redemptions', 'b2b-sales-kit' ); ?><br><input type="number" name="max_redemptions" min="1" max="10000" value="<?php echo esc_attr( absint( $settings['enrollment_default_max_redemptions'] ) ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Maximum pending accounts for this enrollment', 'b2b-sales-kit' ); ?><br><input type="number" name="max_pending_children" min="0" max="10000" value="<?php echo esc_attr( absint( $settings['enrollment_max_pending_children_per_parent'] ) ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Registration role (optional)', 'b2b-sales-kit' ); ?><br><select name="registration_role_id"><option value="0"><?php esc_html_e( 'Use first available role', 'b2b-sales-kit' ); ?></option><?php foreach ( $roles as $role ) : ?><option value="<?php echo esc_attr( $role->ID ); ?>"><?php echo esc_html( $role->post_title ); ?></option><?php endforeach; ?></select></label></p>
				<p><label><input type="checkbox" name="requires_approval" value="yes" <?php checked( 'yes', $settings['enrollment_require_parent_approval'] ); ?>> <?php esc_html_e( 'Require parent approval', 'b2b-sales-kit' ); ?></label></p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Create Enrollment Link', 'b2b-sales-kit' ); ?></button>
				<span class="b2bsk-enrollment-result" aria-live="polite"></span>
			</form>
			<?php if ( ! empty( $records ) ) : ?>
				<h4><?php esc_html_e( 'Your Enrollments', 'b2b-sales-kit' ); ?></h4>
				<table class="shop_table shop_table_responsive b2bsk-enrollment-table"><thead><tr><th><?php esc_html_e( 'Label', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Target', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Type', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Usage', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Expires', 'b2b-sales-kit' ); ?></th><th><?php esc_html_e( 'Action', 'b2b-sales-kit' ); ?></th></tr></thead><tbody>
				<?php foreach ( $records as $record ) : ?>
					<?php $redemptions = B2BSK_Enrollment_Repository::get_redemptions_for_enrollment( $record->id ); ?>
					<tr>
						<td data-title="<?php esc_attr_e( 'Label', 'b2b-sales-kit' ); ?>"><?php echo esc_html( $record->label ? $record->label : __( 'Untitled enrollment', 'b2b-sales-kit' ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Target', 'b2b-sales-kit' ); ?>"><?php echo esc_html( $record->target_email_hint ? $record->target_email_hint : __( 'Any allowed email', 'b2b-sales-kit' ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Type', 'b2b-sales-kit' ); ?>"><?php echo esc_html( 'reusable' === $record->mode ? __( 'Reusable', 'b2b-sales-kit' ) : __( 'Single-use', 'b2b-sales-kit' ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Status', 'b2b-sales-kit' ); ?>"><?php echo esc_html( ucfirst( $record->status ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Usage', 'b2b-sales-kit' ); ?>"><?php echo esc_html( $record->redemption_count . ' / ' . $record->max_redemptions ); ?></td>
						<td data-title="<?php esc_attr_e( 'Expires', 'b2b-sales-kit' ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $record->expires_at . ' UTC' ) ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Action', 'b2b-sales-kit' ); ?>"><?php if ( in_array( $record->status, array( 'active', 'exhausted' ), true ) ) : ?><button type="button" class="button b2bsk-revoke-enrollment" data-enrollment-id="<?php echo esc_attr( $record->id ); ?>"><?php esc_html_e( 'Revoke', 'b2b-sales-kit' ); ?></button><?php else : ?>-<?php endif; ?></td>
					</tr>
					<tr class="b2bsk-enrollment-audit-row"><td colspan="7">
						<details><summary><?php echo esc_html( sprintf( __( 'View redemption history (%d)', 'b2b-sales-kit' ), count( $redemptions ) ) ); ?></summary>
						<?php if ( empty( $redemptions ) ) : ?>
							<p><?php esc_html_e( 'No redemptions yet.', 'b2b-sales-kit' ); ?></p>
						<?php else : ?>
							<ul>
							<?php foreach ( $redemptions as $redemption ) : ?>
								<?php $child = $redemption->child_user_id ? get_user_by( 'id', absint( $redemption->child_user_id ) ) : false; ?>
								<li><?php echo esc_html( ucfirst( $redemption->status ) ); ?> — <?php echo esc_html( $child ? $child->user_email : __( 'Registration not completed', 'b2b-sales-kit' ) ); ?> — <?php echo esc_html( $redemption->created_at ); ?></li>
							<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						</details>
					</td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Confirm an enrollment remains usable under current site policy.
	 *
	 * @param object $enrollment Enrollment record.
	 * @return bool
	 */
	private function enrollment_is_usable( $enrollment ) {
		return $this->is_enabled() && $enrollment && $this->parent_is_eligible( $enrollment->parent_user_id ) && ( 'single' === $enrollment->mode || 'yes' === $this->get_settings()['enrollment_reusable_codes_enabled'] );
	}

	/**
	 * Check parent eligibility.
	 *
	 * @param int $parent_id User ID.
	 * @return bool
	 */
	public function parent_is_eligible( $parent_id ) {
		$parent_id = absint( $parent_id );
		if ( ! $parent_id || ! B2BSK_Helper::is_b2b_user( $parent_id ) || B2BSK_Helper::is_subaccount( $parent_id ) ) {
			return false;
		}
		$approved = get_user_meta( $parent_id, '_b2bsk_account_approved', true );
		if ( 'no' === $approved || 'pending' === $approved ) {
			return false;
		}
		$settings = get_option( 'b2b_sales_kit_general_settings', array() );
		return ( ! isset( $settings['enable_subaccounts'] ) || 'yes' === $settings['enable_subaccounts'] );
	}

	/**
	 * Count direct child accounts.
	 *
	 * @param int  $parent_id Parent ID.
	 * @param bool $pending Whether to count pending children.
	 * @return int
	 */
	private function count_children( $parent_id, $pending = false ) {
		$args = array(
			'number'     => 1,
			'count_total'=> true,
			'fields'     => 'ID',
			'meta_query' => array(
				array( 'key' => '_b2bsk_parent_account_id', 'value' => absint( $parent_id ), 'compare' => '=' ),
			),
		);
		if ( $pending ) {
			$args['meta_query'][] = array( 'key' => '_b2bsk_account_approved', 'value' => 'pending', 'compare' => '=' );
		} else {
			// Rejected children should not permanently consume the parent's cap.
			$args['meta_query'][] = array( 'key' => '_b2bsk_account_approved', 'value' => 'no', 'compare' => '!=' );
		}
		$query = new \WP_User_Query( $args );
		return (int) $query->get_total();
	}

	/**
	 * Create an invite while serializing parent invite/child caps.
	 *
	 * @param int   $parent_id Parent ID.
	 * @param array $settings Enrollment settings.
	 * @param array $args Repository arguments.
	 * @return array|\WP_Error
	 */
	private function create_enrollment_with_parent_limits( $parent_id, $settings, $args ) {
		global $wpdb;
		$lock_name = 'b2bsk_enrollment_parent_create_' . absint( $parent_id );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) ) ) {
			return new \WP_Error( 'enrollment_busy', __( 'This parent account is busy. Please try again.', 'b2b-sales-kit' ) );
		}
		try {
			if ( B2BSK_Enrollment_Repository::count_active_for_parent( $parent_id ) >= max( 1, absint( $settings['enrollment_max_active_invites_per_parent'] ) ) ) {
				return new \WP_Error( 'enrollment_invite_limit', __( 'Your account has reached its active-enrollment limit. Revoke an unused link before creating another.', 'b2b-sales-kit' ) );
			}
			if ( $this->count_children( $parent_id, false ) >= max( 1, absint( $settings['enrollment_max_active_children_per_parent'] ) ) ) {
				return new \WP_Error( 'enrollment_parent_limit', __( 'Your account has reached its child-account limit.', 'b2b-sales-kit' ) );
			}
			return B2BSK_Enrollment_Repository::create( $args );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Reserve a slot while serializing all child-cap checks for the parent.
	 *
	 * @param object $enrollment Enrollment record.
	 * @param string $email Registration email.
	 * @param string $ip_hash Hashed client IP.
	 * @return array|\WP_Error
	 */
	private function reserve_with_parent_limits( $enrollment, $email, $ip_hash ) {
		global $wpdb;
		$parent_id = absint( $enrollment->parent_user_id );
		$lock_name = 'b2bsk_enrollment_parent_' . $parent_id;
		$locked    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
		if ( 1 !== $locked ) {
			return new \WP_Error( 'enrollment_busy', __( 'This enrollment is busy. Please try again.', 'b2b-sales-kit' ) );
		}

		try {
			$settings        = $this->get_settings();
			$reserved_count  = B2BSK_Enrollment_Repository::count_reserved_for_parent( $parent_id );
			$pending_count   = $this->count_children( $parent_id, true );
			$pending_cap     = max( 1, absint( $settings['enrollment_max_pending_children_per_parent'] ) );
			$enrollment_pending_count = B2BSK_Enrollment_Repository::count_pending_children( $enrollment->id ) + B2BSK_Enrollment_Repository::count_reserved_for_enrollment( $enrollment->id );
			if ( $this->count_children( $parent_id, false ) + $reserved_count >= max( 1, absint( $settings['enrollment_max_active_children_per_parent'] ) ) ) {
				return new \WP_Error( 'enrollment_parent_limit', __( 'This parent account has reached its child-account limit.', 'b2b-sales-kit' ) );
			}
			if ( $pending_count + $reserved_count >= $pending_cap || ( absint( $enrollment->max_pending_children ) && $enrollment_pending_count >= absint( $enrollment->max_pending_children ) ) ) {
				return new \WP_Error( 'enrollment_pending_limit', __( 'This parent or enrollment has reached its pending-account limit.', 'b2b-sales-kit' ) );
			}
			if ( B2BSK_Enrollment_Repository::count_recent_redemptions( $parent_id, HOUR_IN_SECONDS ) >= (int) $settings['enrollment_rate_limit'] ) {
				return new \WP_Error( 'enrollment_parent_rate_limited', __( 'This parent account has reached its enrollment rate limit. Please try again later.', 'b2b-sales-kit' ) );
			}
			$claim_id = B2BSK_Enrollment_Repository::generate_claim_id();
			return B2BSK_Enrollment_Repository::reserve( $enrollment, $email, $claim_id, $ip_hash );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Get the configured registration URL.
	 *
	 * @return string
	 */
	public function registration_url() {
		$settings = $this->get_settings();
		$url = ! empty( $settings['enrollment_registration_page_url'] ) ? esc_url_raw( $settings['enrollment_registration_page_url'] ) : home_url( '/child-registration/' );
		return $url;
	}

	/**
	 * Get the first published registration role.
	 *
	 * @return int
	 */
	private function get_first_published_role_id() {
		$roles = get_posts( array(
			'post_type'      => 'b2bsk_reg_role',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		) );
		return ! empty( $roles ) ? absint( $roles[0] ) : 0;
	}

	/**
	 * Persist the server-selected role into the short-lived session.
	 *
	 * @param int $role_id Registration role ID.
	 * @return void
	 */
	private function remember_session_role( $role_id ) {
		$session_id = isset( $_COOKIE['b2bsk_enrollment_session'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['b2bsk_enrollment_session'] ) ) : '';
		$session    = $this->get_session();
		if ( ! $session_id || ! is_array( $session ) || ! $role_id ) {
			return;
		}
		$session['registration_role_id'] = absint( $role_id );
		set_transient( $this->session_key( $session_id ), $session, self::SESSION_TTL );
	}

	/**
	 * Get current enrollment session.
	 *
	 * @return array|false
	 */
	private function get_session() {
		$session_id = isset( $_COOKIE['b2bsk_enrollment_session'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['b2bsk_enrollment_session'] ) ) : '';
		if ( ! $session_id || strlen( $session_id ) > 128 ) {
			return false;
		}
		$session = get_transient( $this->session_key( $session_id ) );
		return is_array( $session ) ? $session : false;
	}

	/**
	 * Get session transient key.
	 *
	 * @param string $session_id Session ID.
	 * @return string
	 */
	private function session_key( $session_id ) {
		return 'b2bsk_enrollment_session_' . substr( B2BSK_Enrollment_Repository::hash_value( $session_id ), 0, 32 );
	}

	/**
	 * Set a secure session cookie.
	 *
	 * @param string $session_id Session ID.
	 * @return void
	 */
	private function set_session_cookie( $session_id ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie( 'b2bsk_enrollment_session', $session_id, array(
			'expires'  => time() + self::SESSION_TTL,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
		$_COOKIE['b2bsk_enrollment_session'] = $session_id;
	}

	/**
	 * Clear the short-lived enrollment session cookie after completion.
	 *
	 * @return void
	 */
	private function clear_session_cookie() {
		if ( ! headers_sent() ) {
			setcookie( 'b2bsk_enrollment_session', '', array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			) );
		}
		unset( $_COOKIE['b2bsk_enrollment_session'] );
	}

	/**
	 * Hash the connecting IP without retaining it.
	 *
	 * @return string
	 */
	private function client_ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return substr( B2BSK_Enrollment_Repository::hash_value( $ip ), 0, 64 );
	}

	/**
	 * Increment and check a transient rate limit.
	 *
	 * @param string $key Rate-limit key.
	 * @param int    $limit Maximum attempts.
	 * @param int    $window Window in seconds.
	 * @return bool
	 */
	private function rate_limit( $key, $limit, $window ) {
		global $wpdb;
		$hash      = substr( md5( $key ), 0, 24 );
		$lock_name = 'b2bsk_enrollment_rl_' . $hash;
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock_name ) ) ) {
			return false;
		}
		try {
			$transient_key = 'b2bsk_enrollment_rl_' . $hash;
			$count = get_transient( $transient_key );
			$count = false === $count ? 0 : absint( $count );
			if ( $count >= max( 1, $limit ) ) {
				return false;
			}
			set_transient( $transient_key, $count + 1, $window );
			return true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}
}

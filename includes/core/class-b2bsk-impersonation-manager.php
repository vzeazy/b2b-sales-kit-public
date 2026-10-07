<?php
/**
 * B2B Sales Kit Impersonation Manager
 *
 * @package B2B Sales Kit
 * @subpackage Core
 * @since 1.0.0
 */

namespace B2BSalesKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Impersonation Manager class.
 *
 * Handles secure session-based impersonation for "Shop as Group" functionality.
 *
 * @since 1.0.0
 */
class B2BSK_Impersonation_Manager {

	/**
	 * Session key for impersonation data.
	 *
	 * @var string
	 */
	const SESSION_KEY = 'b2bsk_impersonation';

	/**
	 * Cookie name for impersonation.
	 *
	 * @var string
	 */
	const COOKIE_NAME = 'b2bsk_impersonation_token';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_notice' ), 100 );
		add_action( 'wp_ajax_b2b_sales_kit_exit_impersonation', array( $this, 'handle_exit_impersonation' ) );
		
		// Filter hooks for group context
		add_filter( 'b2bsk_get_user_group', array( $this, 'filter_user_group' ), 999, 2 );
		add_filter( 'b2bsk_is_b2b_user', array( $this, 'filter_is_b2b_user' ), 999, 2 );
	}

	/**
	 * Initialize impersonation system.
	 */
	public function init() {
		if ( ! is_admin() ) {
			$this->check_impersonation_cookie();
		}
	}

	/**
	 * Start impersonation session.
	 *
	 * @param int $group_id Group ID to impersonate.
	 * @return bool True on success, false on failure.
	 */
	public function start_impersonation( $group_id ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			return false;
		}

		// Generate secure token
		$token = wp_generate_password( 32, false );
		$data = array(
			'group_id' => $group_id,
			'user_id' => get_current_user_id(),
			'timestamp' => time(),
			'token' => $token,
		);

		// Store in user meta (server-side validation)
		update_user_meta( get_current_user_id(), 'b2bsk_impersonation_data', $data );

		// Set secure cookie
		$expire = time() + HOUR_IN_SECONDS;
		$secure = is_ssl();
		$httponly = true;
		
		setcookie(
			self::COOKIE_NAME,
			$token,
			$expire,
			COOKIEPATH,
			COOKIE_DOMAIN,
			$secure,
			$httponly
		);

		// Store in session if available
		if ( isset( $_SESSION ) ) {
			$_SESSION[ self::SESSION_KEY ] = $data;
		}

		return true;
	}

	/**
	 * End impersonation session.
	 *
	 * @return bool True on success.
	 */
	public function end_impersonation() {
		// Clear user meta
		delete_user_meta( get_current_user_id(), 'b2bsk_impersonation_data' );

		// Clear cookie
		setcookie(
			self::COOKIE_NAME,
			'',
			time() - 3600,
			COOKIEPATH,
			COOKIE_DOMAIN,
			is_ssl(),
			true
		);

		// Clear session
		if ( isset( $_SESSION[ self::SESSION_KEY ] ) ) {
			unset( $_SESSION[ self::SESSION_KEY ] );
		}

		return true;
	}

	/**
	 * Check if currently impersonating.
	 *
	 * @return int|false Group ID if impersonating, false otherwise.
	 */
	public function get_impersonated_group_id() {
		if ( ! isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return false;
		}

		$token = sanitize_text_field( $_COOKIE[ self::COOKIE_NAME ] );
		if ( empty( $token ) ) {
			return false;
		}

		// Verify token against user meta
		$data = get_user_meta( get_current_user_id(), 'b2bsk_impersonation_data', true );
		if ( ! is_array( $data ) || ! isset( $data['token'] ) || $data['token'] !== $token ) {
			return false;
		}

		// Check expiration (1 hour)
		if ( time() - $data['timestamp'] > HOUR_IN_SECONDS ) {
			$this->end_impersonation();
			return false;
		}

		return absint( $data['group_id'] );
	}

	/**
	 * Check impersonation cookie on frontend.
	 */
	private function check_impersonation_cookie() {
		$group_id = $this->get_impersonated_group_id();
		if ( $group_id ) {
			// Refresh cookie expiration
			$token = sanitize_text_field( $_COOKIE[ self::COOKIE_NAME ] );
			setcookie(
				self::COOKIE_NAME,
				$token,
				time() + HOUR_IN_SECONDS,
				COOKIEPATH,
				COOKIE_DOMAIN,
				is_ssl(),
				true
			);
		}
	}

	/**
	 * Add admin bar notice when impersonating.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_admin_bar_notice( $wp_admin_bar ) {
		$group_id = $this->get_impersonated_group_id();
		if ( ! $group_id ) {
			return;
		}

		$group = get_post( $group_id );
		if ( ! $group ) {
			return;
		}

		// Add main notice
		$wp_admin_bar->add_node( array(
			'id' => 'b2bsk-impersonation',
			'title' => sprintf(
				/* translators: %s: group name */
				__( '👁 Viewing store as %s', 'b2b-sales-kit' ),
				esc_html( $group->post_title )
			),
			'meta' => array(
				'class' => 'b2bsk-impersonation-notice',
			),
		) );

		// Add exit link
		$wp_admin_bar->add_node( array(
			'parent' => 'b2bsk-impersonation',
			'id' => 'b2bsk-exit-impersonation',
			'title' => __( 'Exit Simulation', 'b2b-sales-kit' ),
			'href' => '#',
			'meta' => array(
				'onclick' => 'b2bsk_exit_impersonation(); return false;',
			),
		) );

		// Add inline styles and script
		add_action( 'wp_head', array( $this, 'add_impersonation_styles' ) );
		add_action( 'admin_head', array( $this, 'add_impersonation_styles' ) );
		// Define the exit handler early (header) so the admin-bar click works even before footer loads.
		add_action( 'wp_head', array( $this, 'add_impersonation_script' ) );
		add_action( 'admin_head', array( $this, 'add_impersonation_script' ) );
		add_action( 'wp_footer', array( $this, 'add_impersonation_script' ) );
		add_action( 'admin_footer', array( $this, 'add_impersonation_script' ) );
	}

	/**
	 * Add impersonation notice styles.
	 */
	public function add_impersonation_styles() {
		?>
		<style>
			#wpadminbar .b2bsk-impersonation-notice > a {
				background-color: #f39c12 !important;
				color: #fff !important;
			}
			#wpadminbar .b2bsk-impersonation-notice:hover > a {
				background-color: #e67e22 !important;
			}
		</style>
		<?php
	}

	/**
	 * Add impersonation exit script.
	 */
	public function add_impersonation_script() {
		?>
		<script>
			(function() {
				// Avoid redefining the handler (we print this in both head and footer).
				if ( window.b2bskExitImpersonationLoaded ) {
					return;
				}
				window.b2bskExitImpersonationLoaded = true;

				var ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
				var nonce = '<?php echo esc_js( wp_create_nonce( 'b2bsk_exit_impersonation' ) ); ?>';
				var confirmText = '<?php echo esc_js( __( 'Exit group simulation mode?', 'b2b-sales-kit' ) ); ?>';

				function postExitSimulation() {
					var body = 'action=b2b_sales_kit_exit_impersonation&security=' + encodeURIComponent( nonce );

					if ( window.fetch ) {
						return fetch( ajaxUrl, {
							method: 'POST',
							credentials: 'same-origin',
							headers: {
								'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
							},
							body: body
						} );
					}

					// Fallback for older browsers or environments without fetch.
					return new Promise( function( resolve, reject ) {
						var xhr = new XMLHttpRequest();
						xhr.open( 'POST', ajaxUrl, true );
						xhr.setRequestHeader( 'Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8' );
						xhr.onload = function() { resolve( xhr ); };
						xhr.onerror = reject;
						xhr.send( body );
					} );
				}

				window.b2bsk_exit_impersonation = function() {
					if ( ! window.confirm( confirmText ) ) {
						return;
					}

					postExitSimulation()
						.then( function() {
							window.location.reload();
						} )
						.catch( function() {
							// If the AJAX call fails for any reason, a reload will still clear the session if it expired.
							window.location.reload();
						} );
				};
			})();
		</script>
		<?php
	}

	/**
	 * Handle AJAX exit impersonation request.
	 */
	public function handle_exit_impersonation() {
		check_ajax_referer( 'b2bsk_exit_impersonation', 'security' );

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ), 403 );
		}

		$this->end_impersonation();
		wp_send_json_success();
	}

	/**
	 * Filter user group when impersonating.
	 *
	 * @param int|false $group_id Original group ID.
	 * @param int       $user_id  User ID.
	 * @return int|false Modified group ID.
	 */
	public function filter_user_group( $group_id, $user_id ) {
		// Only allow admins to impersonate and only on frontend
		if ( is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return $group_id;
		}
		
		$impersonated_group_id = $this->get_impersonated_group_id();
		if ( $impersonated_group_id ) {
			return $impersonated_group_id;
		}
		return $group_id;
	}

	/**
	 * Filter B2B user status when impersonating.
	 *
	 * @param bool $is_b2b   Original B2B status.
	 * @param int  $user_id  User ID.
	 * @return bool Modified B2B status.
	 */
	public function filter_is_b2b_user( $is_b2b, $user_id ) {
		// Only allow admins to impersonate and only on frontend
		if ( is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return $is_b2b;
		}
		
		$impersonated_group_id = $this->get_impersonated_group_id();
		if ( $impersonated_group_id ) {
			return true; // When impersonating a group, always treat as B2B user
		}
		return $is_b2b;
	}
}

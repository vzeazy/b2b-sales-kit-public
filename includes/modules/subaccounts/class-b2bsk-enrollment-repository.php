<?php
/**
 * Parent-account enrollment persistence and token lifecycle.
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
 * Stores parent-account enrollment records and redemptions.
 */
class B2BSK_Enrollment_Repository {

	/**
	 * Database schema version.
	 *
	 * @var string
	 */
	const SCHEMA_VERSION = '1.0.1';

	/**
	 * Get the enrollment table name.
	 *
	 * @return string
	 */
	public static function enrollments_table() {
		global $wpdb;
		return $wpdb->prefix . 'b2bsk_enrollments';
	}

	/**
	 * Get the redemption table name.
	 *
	 * @return string
	 */
	public static function redemptions_table() {
		global $wpdb;
		return $wpdb->prefix . 'b2bsk_enrollment_redemptions';
	}

	/**
	 * Check whether both enrollment tables exist.
	 *
	 * @return bool
	 */
	private static function tables_exist() {
		global $wpdb;
		$enrollments_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::enrollments_table() ) ) ) === self::enrollments_table();
		$redemptions_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::redemptions_table() ) ) ) === self::redemptions_table();
		return $enrollments_ready && $redemptions_ready;
	}

	/**
	 * Ensure the enrollment tables exist.
	 *
	 * This is called from activation and from the module bootstrap so an
	 * existing installation receives the schema without requiring a second
	 * manual activation.
	 *
	 * @return void
	 */
	public static function ensure_tables() {
		if ( get_option( 'b2b_sales_kit_enrollment_schema_version', '' ) === self::SCHEMA_VERSION && self::tables_exist() ) {
			return;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$enrollments_sql = "CREATE TABLE " . self::enrollments_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			parent_user_id bigint(20) unsigned NOT NULL,
			token_prefix varchar(16) NOT NULL,
			token_hash char(64) NOT NULL,
			mode varchar(12) NOT NULL DEFAULT 'single',
			status varchar(12) NOT NULL DEFAULT 'active',
			label varchar(190) NOT NULL DEFAULT '',
			registration_role_id bigint(20) unsigned NOT NULL DEFAULT 0,
			requires_approval tinyint(1) unsigned NOT NULL DEFAULT 1,
			target_email_hash char(64) NOT NULL DEFAULT '',
			target_email_hint varchar(190) NOT NULL DEFAULT '',
			allowed_domain_hashes longtext NULL,
			max_redemptions bigint(20) unsigned NOT NULL DEFAULT 1,
			redemption_count bigint(20) unsigned NOT NULL DEFAULT 0,
			max_pending_children bigint(20) unsigned NOT NULL DEFAULT 0,
			expires_at datetime NOT NULL,
			reserved_until datetime NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			last_redeemed_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY parent_status (parent_user_id,status),
			KEY expires_status (expires_at,status),
			KEY token_prefix (token_prefix)
		) $charset_collate;";

		$redemptions_sql = "CREATE TABLE " . self::redemptions_table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			enrollment_id bigint(20) unsigned NOT NULL,
			parent_user_id bigint(20) unsigned NOT NULL,
			child_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email_hash char(64) NOT NULL DEFAULT '',
			claim_id_hash char(64) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'reserved',
			created_at datetime NOT NULL,
			completed_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY claim_id_hash (claim_id_hash),
			KEY enrollment_email (enrollment_id,email_hash),
			KEY enrollment_status (enrollment_id,status),
			KEY parent_status (parent_user_id,status),
			KEY child_user_id (child_user_id)
		) $charset_collate;";

		$dbdelta_results = array_merge( (array) dbDelta( $enrollments_sql ), (array) dbDelta( $redemptions_sql ) );
		if ( self::tables_exist() ) {
			update_option( 'b2b_sales_kit_enrollment_schema_version', self::SCHEMA_VERSION, false );
		} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: enrollment schema migration did not create both tables. ' . wp_json_encode( $dbdelta_results ) );
		}
	}

	/**
	 * Create a new enrollment and return the raw token once.
	 *
	 * @param array $args Enrollment arguments.
	 * @return array|\WP_Error
	 */
	public static function create( $args ) {
		self::ensure_tables();
		global $wpdb;

		$parent_user_id = absint( $args['parent_user_id'] ?? 0 );
		$parent         = $parent_user_id ? get_user_by( 'id', $parent_user_id ) : false;
		$parent_status  = $parent_user_id ? get_user_meta( $parent_user_id, '_b2bsk_account_approved', true ) : '';
		if ( ! $parent || ! B2BSK_Helper::is_b2b_user( $parent_user_id ) || 'subaccount' === get_user_meta( $parent_user_id, '_b2bsk_account_type', true ) || in_array( $parent_status, array( 'no', 'pending' ), true ) ) {
			return new \WP_Error( 'invalid_parent', __( 'The enrollment parent is not eligible.', 'b2b-sales-kit' ) );
		}

		$mode = ( isset( $args['mode'] ) && 'reusable' === $args['mode'] ) ? 'reusable' : 'single';
		$max_redemptions = ( 'single' === $mode ) ? 1 : max( 1, absint( $args['max_redemptions'] ?? 1 ) );
		$expires_at = isset( $args['expires_at'] ) ? sanitize_text_field( $args['expires_at'] ) : '';
		$expires_timestamp = strtotime( $expires_at . ' UTC' );

		if ( ! $expires_timestamp || $expires_timestamp <= time() ) {
			return new \WP_Error( 'invalid_expiry', __( 'The enrollment expiration must be in the future.', 'b2b-sales-kit' ) );
		}

		$raw_token   = self::generate_token();
		$token_hash   = self::hash_token( $raw_token );
		$now         = current_time( 'mysql', true );
		$target_hash = ! empty( $args['target_email'] ) ? self::hash_email( $args['target_email'] ) : '';
		$target_hint = ! empty( $args['target_email'] ) ? self::mask_email( $args['target_email'] ) : '';
		$domains     = self::normalize_domains( $args['allowed_domains'] ?? array() );
		$domain_hashes = array();
		foreach ( $domains as $domain ) {
			$domain_hashes[] = self::hash_value( $domain );
		}

		$data = array(
			'parent_user_id'         => absint( $args['parent_user_id'] ?? 0 ),
			'token_prefix'           => substr( $raw_token, 0, 16 ),
			'token_hash'             => $token_hash,
			'mode'                   => $mode,
			'status'                 => 'active',
			'label'                  => sanitize_text_field( $args['label'] ?? '' ),
			'registration_role_id'   => absint( $args['registration_role_id'] ?? 0 ),
			'requires_approval'      => empty( $args['requires_approval'] ) ? 0 : 1,
			'target_email_hash'      => $target_hash,
			'target_email_hint'      => $target_hint,
			'allowed_domain_hashes'  => wp_json_encode( $domain_hashes ),
			'max_redemptions'        => $max_redemptions,
			'redemption_count'       => 0,
			'max_pending_children'   => absint( $args['max_pending_children'] ?? 0 ),
			'expires_at'             => gmdate( 'Y-m-d H:i:s', $expires_timestamp ),
			'reserved_until'         => null,
			'created_by'             => absint( $args['created_by'] ?? get_current_user_id() ),
			'created_at'             => $now,
			'updated_at'             => $now,
		);

		$format = array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s' );
		$inserted = $wpdb->insert( self::enrollments_table(), $data, $format );
		if ( false === $inserted ) {
			return new \WP_Error( 'enrollment_insert_failed', __( 'Unable to create the enrollment. Please try again.', 'b2b-sales-kit' ) );
		}

		$id = (int) $wpdb->insert_id;
		do_action( 'b2bsk_enrollment_created', $id, $data );

		return array(
			'id'          => $id,
			'raw_token'   => $raw_token,
			'token_prefix'=> $data['token_prefix'],
			'data'        => $data,
		);
	}

	/**
	 * Find an enrollment by a raw bearer token.
	 *
	 * @param string $raw_token Raw token.
	 * @return object|false
	 */
	public static function find_by_token( $raw_token ) {
		self::ensure_tables();
		$raw_token = strtolower( trim( (string) $raw_token ) );
		if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $raw_token ) ) {
			return false;
		}

		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::enrollments_table() . ' WHERE token_hash = %s LIMIT 1',
				self::hash_token( $raw_token )
			)
		);

		if ( ! $row ) {
			return false;
		}

		self::expire_if_needed( $row );
		if ( 'active' !== $row->status ) {
			return false;
		}

		return $row;
	}

	/**
	 * Find an enrollment by ID and confirm it is currently usable.
	 *
	 * @param int $id Enrollment ID.
	 * @return object|false
	 */
	public static function find_active( $id ) {
		self::ensure_tables();
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::enrollments_table() . ' WHERE id = %d LIMIT 1', absint( $id ) ) );
		if ( ! $row ) {
			return false;
		}
		self::expire_if_needed( $row );
		return ( 'active' === $row->status ) ? $row : false;
	}

	/**
	 * Reserve one redemption slot atomically.
	 *
	 * @param object $enrollment Enrollment record.
	 * @param string $email Email being registered.
	 * @param string $claim_id Claim identifier.
	 * @param string $ip_hash Privacy-safe IP hash.
	 * @return array|\WP_Error
	 */
	public static function reserve( $enrollment, $email, $claim_id, $ip_hash = '' ) {
		self::ensure_tables();
		global $wpdb;

		$enrollment_id = is_object( $enrollment ) ? absint( $enrollment->id ) : absint( $enrollment['id'] ?? 0 );
		$email_hash    = self::hash_email( $email );
		$claim_hash    = self::hash_value( $claim_id );
		$now                = current_time( 'mysql', true );
		$reservation_cutoff = gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS );

		// Lock the enrollment row so duplicate email checks and slot claims are
		// serialized under concurrent registration requests.
		$wpdb->query( 'START TRANSACTION' );
		$locked_enrollment = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::enrollments_table() . ' WHERE id = %d FOR UPDATE', $enrollment_id ) );
		if ( ! $locked_enrollment || 'active' !== $locked_enrollment->status || empty( $locked_enrollment->expires_at ) || strtotime( $locked_enrollment->expires_at . ' UTC' ) <= time() ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'enrollment_unavailable', __( 'This enrollment is no longer available.', 'b2b-sales-kit' ) );
		}
		$enrollment = $locked_enrollment;

		// Release abandoned reservations before calculating the available count.
		$released_count = $wpdb->query( $wpdb->prepare(
			"UPDATE " . self::redemptions_table() . " SET status = 'released' WHERE enrollment_id = %d AND status = 'reserved' AND created_at < %s",
			$enrollment_id,
			$reservation_cutoff
		) );
		if ( $released_count ) {
			$wpdb->query( $wpdb->prepare(
				'UPDATE ' . self::enrollments_table() . ' SET redemption_count = GREATEST(redemption_count - %d, 0), status = \'active\', updated_at = %s WHERE id = %d',
				absint( $released_count ),
				$now,
				$enrollment_id
			) );
		}

		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM " . self::redemptions_table() . " WHERE enrollment_id = %d AND email_hash = %s AND status IN ('reserved','completed') LIMIT 1",
			$enrollment_id,
			$email_hash
		) );
		if ( $existing ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'email_already_enrolled', __( 'This email address has already used this enrollment.', 'b2b-sales-kit' ) );
		}

		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE " . self::enrollments_table() . " SET redemption_count = redemption_count + 1, updated_at = %s WHERE id = %d AND status = 'active' AND expires_at > %s AND redemption_count < max_redemptions",
			$now,
			$enrollment_id,
			$now
		) );
		if ( 1 !== (int) $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'enrollment_unavailable', __( 'This enrollment is no longer available.', 'b2b-sales-kit' ) );
		}

		$inserted = $wpdb->insert(
			self::redemptions_table(),
			array(
				'enrollment_id' => $enrollment_id,
				'parent_user_id'=> absint( $enrollment->parent_user_id ),
				'email_hash'    => $email_hash,
				'claim_id_hash' => $claim_hash,
				'ip_hash'       => sanitize_text_field( $ip_hash ),
				'status'        => 'reserved',
				'created_at'    => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'redemption_insert_failed', __( 'Unable to reserve the enrollment. Please try again.', 'b2b-sales-kit' ) );
		}

		// Mark the enrollment exhausted immediately when its final slot is claimed.
		$wpdb->query( $wpdb->prepare(
			"UPDATE " . self::enrollments_table() . " SET status = 'exhausted', updated_at = %s WHERE id = %d AND redemption_count >= max_redemptions",
			$now,
			$enrollment_id
		) );
		$redemption_id = (int) $wpdb->insert_id;
		$wpdb->query( 'COMMIT' );

		return array(
			'redemption_id' => $redemption_id,
			'claim_id'      => $claim_id,
			'claim_hash'    => $claim_hash,
			'enrollment_id' => $enrollment_id,
		);
	}

	/**
	 * Complete a reservation after a user has been created.
	 *
	 * @param string $claim_id Claim identifier.
	 * @param int    $child_user_id New user ID.
	 * @return bool
	 */
	public static function complete( $claim_id, $child_user_id ) {
		self::ensure_tables();
		global $wpdb;
		$now        = current_time( 'mysql', true );
		$claim_hash = self::hash_value( $claim_id );

		// Lock both records and re-check policy. A reservation may have been
		// created before a parent revoked the invite or was deleted/suspended.
		$wpdb->query( 'START TRANSACTION' );
		$redemption = $wpdb->get_row( $wpdb->prepare(
			'SELECT id, enrollment_id FROM ' . self::redemptions_table() . ' WHERE claim_id_hash = %s AND status = \'reserved\' LIMIT 1',
			$claim_hash
		) );
		$row = $redemption ? $wpdb->get_row( $wpdb->prepare( 'SELECT parent_user_id, status AS enrollment_status, expires_at FROM ' . self::enrollments_table() . ' WHERE id = %d FOR UPDATE', absint( $redemption->enrollment_id ) ) ) : false;
		$locked_redemption = $row ? $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . self::redemptions_table() . ' WHERE id = %d AND claim_id_hash = %s AND status = \'reserved\' FOR UPDATE', absint( $redemption->id ), $claim_hash ) ) : false;
		if ( ! $locked_redemption ) {
			$row = false;
		}
		if ( $row ) {
			$row->id            = absint( $locked_redemption->id );
			$row->enrollment_id = absint( $redemption->enrollment_id );
		}

		$parent = $row ? get_user_by( 'id', absint( $row->parent_user_id ) ) : false;
		$parent_eligible = $parent && B2BSK_Helper::is_b2b_user( absint( $row->parent_user_id ) ) && 'subaccount' !== get_user_meta( $row->parent_user_id, '_b2bsk_account_type', true ) && ! in_array( get_user_meta( $row->parent_user_id, '_b2bsk_account_approved', true ), array( 'no', 'pending' ), true );
		if ( ! $row || ! in_array( $row->enrollment_status, array( 'active', 'exhausted' ), true ) || empty( $row->expires_at ) || strtotime( $row->expires_at . ' UTC' ) <= time() || ! $parent_eligible ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE " . self::redemptions_table() . " SET status = 'completed', child_user_id = %d, completed_at = %s WHERE id = %d AND status = 'reserved'",
			absint( $child_user_id ),
			$now,
			absint( $row->id )
		) );
		if ( 1 !== (int) $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		$wpdb->update(
			self::enrollments_table(),
			array( 'last_redeemed_at' => $now, 'updated_at' => $now ),
			array( 'id' => absint( $row->enrollment_id ) ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		$wpdb->query( 'COMMIT' );
		do_action( 'b2bsk_enrollment_redeemed', absint( $row->enrollment_id ), absint( $child_user_id ) );
		return true;
	}

	/**
	 * Release a failed reservation and return its slot.
	 *
	 * @param string $claim_id Claim identifier.
	 * @return bool
	 */
	public static function release( $claim_id ) {
		self::ensure_tables();
		global $wpdb;
		$claim_hash = self::hash_value( $claim_id );
		$now        = current_time( 'mysql', true );
		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, enrollment_id FROM ' . self::redemptions_table() . ' WHERE claim_id_hash = %s AND status = \'reserved\' LIMIT 1', $claim_hash ) );
		$enrollment = $row ? $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . self::enrollments_table() . ' WHERE id = %d FOR UPDATE', absint( $row->enrollment_id ) ) ) : false;
		$locked_row = $enrollment && $row ? $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . self::redemptions_table() . ' WHERE id = %d AND claim_id_hash = %s AND status = \'reserved\' FOR UPDATE', absint( $row->id ), $claim_hash ) ) : false;
		if ( ! $locked_row ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE " . self::redemptions_table() . " SET status = 'released' WHERE id = %d AND status = 'reserved'", absint( $locked_row->id ) ) );
		if ( 1 !== (int) $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::enrollments_table() . " SET redemption_count = GREATEST(redemption_count - 1, 0), status = IF(status = 'exhausted', 'active', status), updated_at = %s WHERE id = %d", $now, absint( $row->enrollment_id ) ) );
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Expire old enrollments and release stale reservations.
	 *
	 * @return int Number of enrollment rows updated.
	 */
	public static function cleanup_expired() {
		self::ensure_tables();
		global $wpdb;
		$now = current_time( 'mysql', true );
		$updated = (int) $wpdb->query( $wpdb->prepare( "UPDATE " . self::enrollments_table() . " SET status = 'expired', updated_at = %s WHERE status = 'active' AND expires_at <= %s", $now, $now ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS );
		$stale = $wpdb->get_results( $wpdb->prepare( "SELECT id, enrollment_id FROM " . self::redemptions_table() . " WHERE status = 'reserved' AND created_at < %s LIMIT 1000", $cutoff ) );
		foreach ( $stale as $row ) {
			$released = $wpdb->query( $wpdb->prepare( "UPDATE " . self::redemptions_table() . " SET status = 'released' WHERE id = %d AND status = 'reserved'", absint( $row->id ) ) );
			if ( $released ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::enrollments_table() . " SET redemption_count = GREATEST(redemption_count - 1, 0), status = IF(status = 'exhausted', 'active', status), updated_at = %s WHERE id = %d", $now, absint( $row->enrollment_id ) ) );
			}
		}
		return $updated;
	}

	/**
	 * Revoke an enrollment owned by a parent.
	 *
	 * @param int $id Enrollment ID.
	 * @param int $parent_user_id Parent user ID.
	 * @return bool
	 */
	public static function revoke( $id, $parent_user_id ) {
		self::ensure_tables();
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->query( 'START TRANSACTION' );
		$enrollment = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . self::enrollments_table() . ' WHERE id = %d AND parent_user_id = %d AND status IN (\'active\',\'exhausted\') FOR UPDATE', absint( $id ), absint( $parent_user_id ) ) );
		if ( ! $enrollment ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$released = (int) $wpdb->query( $wpdb->prepare( "UPDATE " . self::redemptions_table() . " SET status = 'released' WHERE enrollment_id = %d AND status = 'reserved'", absint( $id ) ) );
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE " . self::enrollments_table() . " SET status = 'revoked', redemption_count = GREATEST(redemption_count - %d, 0), updated_at = %s WHERE id = %d AND status IN ('active','exhausted')", $released, $now, absint( $id ) ) );
		if ( 1 !== (int) $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		$wpdb->query( 'COMMIT' );
		do_action( 'b2bsk_enrollment_revoked', absint( $id ), absint( $parent_user_id ) );
		return true;
	}

	/**
	 * Count active enrollment records owned by a parent.
	 *
	 * @param int $parent_user_id Parent ID.
	 * @return int
	 */
	public static function count_active_for_parent( $parent_user_id ) {
		self::ensure_tables();
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . self::enrollments_table() . " WHERE parent_user_id = %d AND status = 'active' AND expires_at > %s", absint( $parent_user_id ), current_time( 'mysql', true ) ) );
	}

	/**
	 * Revoke all active enrollments for a deleted/suspended parent.
	 *
	 * @param int $parent_user_id Parent ID.
	 * @return int Number revoked.
	 */
	public static function revoke_for_parent( $parent_user_id ) {
		self::ensure_tables();
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->query( $wpdb->prepare( "UPDATE " . self::redemptions_table() . " r INNER JOIN " . self::enrollments_table() . " e ON e.id = r.enrollment_id SET r.status = 'released' WHERE e.parent_user_id = %d AND r.status = 'reserved'", absint( $parent_user_id ) ) );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE " . self::enrollments_table() . " SET status = 'revoked', updated_at = %s WHERE parent_user_id = %d AND status IN ('active','exhausted')", $now, absint( $parent_user_id ) ) );
	}

	/**
	 * Get a parent's enrollment records.
	 *
	 * @param int $parent_user_id Parent ID.
	 * @param int $limit Number of records.
	 * @return array
	 */
	public static function get_for_parent( $parent_user_id, $limit = 100 ) {
		self::ensure_tables();
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::enrollments_table() . ' WHERE parent_user_id = %d ORDER BY created_at DESC LIMIT %d', absint( $parent_user_id ), min( 500, max( 1, absint( $limit ) ) ) ) );
	}

	/**
	 * Get redemption/audit rows for one parent-owned enrollment.
	 *
	 * @param int $enrollment_id Enrollment ID.
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public static function get_redemptions_for_enrollment( $enrollment_id, $limit = 100 ) {
		self::ensure_tables();
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::redemptions_table() . ' WHERE enrollment_id = %d ORDER BY created_at DESC LIMIT %d', absint( $enrollment_id ), min( 500, max( 1, absint( $limit ) ) ) ) );
	}

	/**
	 * Count active reservations for a parent.
	 *
	 * @param int $parent_user_id Parent ID.
	 * @param int $window_seconds Reservation freshness window.
	 * @return int
	 */
	public static function count_reserved_for_parent( $parent_user_id, $window_seconds = 900 ) {
		self::ensure_tables();
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 60, absint( $window_seconds ) ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . self::redemptions_table() . " WHERE parent_user_id = %d AND status = 'reserved' AND created_at >= %s", absint( $parent_user_id ), $cutoff ) );
	}

	/**
	 * Count active reservations for one enrollment.
	 *
	 * @param int $enrollment_id Enrollment ID.
	 * @param int $window_seconds Reservation freshness window.
	 * @return int
	 */
	public static function count_reserved_for_enrollment( $enrollment_id, $window_seconds = 900 ) {
		self::ensure_tables();
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 60, absint( $window_seconds ) ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . self::redemptions_table() . " WHERE enrollment_id = %d AND status = 'reserved' AND created_at >= %s", absint( $enrollment_id ), $cutoff ) );
	}

	/**
	 * Count pending child accounts created through one enrollment.
	 *
	 * @param int $enrollment_id Enrollment ID.
	 * @return int
	 */
	public static function count_pending_children( $enrollment_id ) {
		self::ensure_tables();
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT r.child_user_id) FROM " . self::redemptions_table() . " r INNER JOIN {$wpdb->usermeta} um ON um.user_id = r.child_user_id AND um.meta_key = '_b2bsk_account_approved' AND um.meta_value = 'pending' WHERE r.enrollment_id = %d AND r.status = 'completed'",
			absint( $enrollment_id )
		) );
	}

	/**
	 * Count recent redemption attempts for a parent.
	 *
	 * @param int $parent_user_id Parent user ID.
	 * @param int $seconds Lookback window.
	 * @return int
	 */
	public static function count_recent_redemptions( $parent_user_id, $seconds = HOUR_IN_SECONDS ) {
		self::ensure_tables();
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 60, absint( $seconds ) ) );
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM " . self::redemptions_table() . " WHERE parent_user_id = %d AND status IN ('reserved','completed') AND created_at >= %s",
			absint( $parent_user_id ),
			$since
		) );
	}

	/**
	 * Get a redemption by claim ID.
	 *
	 * @param string $claim_id Claim identifier.
	 * @return object|false
	 */
	public static function get_redemption( $claim_id ) {
		self::ensure_tables();
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::redemptions_table() . ' WHERE claim_id_hash = %s LIMIT 1', self::hash_value( $claim_id ) ) );
	}

	/**
	 * Create a random token.
	 *
	 * @return string
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Create a random claim ID.
	 *
	 * @return string
	 */
	public static function generate_claim_id() {
		return bin2hex( random_bytes( 24 ) );
	}

	/**
	 * Hash a raw token.
	 *
	 * @param string $value Raw token.
	 * @return string
	 */
	public static function hash_token( $value ) {
		return hash_hmac( 'sha256', (string) $value, wp_salt( 'secure_auth' ) );
	}

	/**
	 * Hash a normalized value.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function hash_value( $value ) {
		return hash_hmac( 'sha256', (string) $value, wp_salt( 'auth' ) );
	}

	/**
	 * Normalize and hash an email address.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function hash_email( $email ) {
		return self::hash_value( strtolower( trim( sanitize_email( $email ) ) ) );
	}

	/**
	 * Mask an email for parent-facing audit UI.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function mask_email( $email ) {
		$email = strtolower( trim( sanitize_email( $email ) ) );
		if ( ! is_email( $email ) ) {
			return '';
		}
		$parts = explode( '@', $email, 2 );
		$local = $parts[0];
		return substr( $local, 0, 1 ) . str_repeat( '*', max( 2, min( 8, strlen( $local ) ) ) ) . '@' . $parts[1];
	}

	/**
	 * Normalize domain list.
	 *
	 * @param mixed $domains Domains.
	 * @return array
	 */
	public static function normalize_domains( $domains ) {
		if ( is_string( $domains ) ) {
			$domains = preg_split( '/[,\s]+/', $domains );
		}
		if ( ! is_array( $domains ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $domains as $domain ) {
			$domain = strtolower( ltrim( sanitize_text_field( $domain ), '@' ) );
			if ( $domain && preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain ) ) {
				$normalized[] = $domain;
			}
		}
		return array_values( array_unique( $normalized ) );
	}

	/**
	 * Test an email against enrollment policies.
	 *
	 * @param object $enrollment Enrollment row.
	 * @param string $email Email address.
	 * @return bool
	 */
	public static function email_allowed( $enrollment, $email ) {
		$email = strtolower( trim( sanitize_email( $email ) ) );
		if ( ! $email || ! is_email( $email ) ) {
			return false;
		}
		if ( ! empty( $enrollment->target_email_hash ) && ! hash_equals( $enrollment->target_email_hash, self::hash_email( $email ) ) ) {
			return false;
		}
		$domain_hashes = json_decode( (string) $enrollment->allowed_domain_hashes, true );
		if ( is_array( $domain_hashes ) && ! empty( $domain_hashes ) ) {
			$domain = substr( strrchr( $email, '@' ), 1 );
			if ( ! in_array( self::hash_value( $domain ), $domain_hashes, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Mark expired active records.
	 *
	 * @param object $row Enrollment row.
	 * @return void
	 */
	private static function expire_if_needed( $row ) {
		if ( empty( $row->expires_at ) || strtotime( $row->expires_at . ' UTC' ) > time() ) {
			return;
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE " . self::enrollments_table() . " SET status = 'expired', updated_at = %s WHERE id = %d AND status = 'active'", current_time( 'mysql', true ), absint( $row->id ) ) );
		$row->status = 'expired';
	}
}

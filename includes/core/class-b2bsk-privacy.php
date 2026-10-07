<?php
/**
 * GDPR / privacy exporters and erasers for B2B Sales Kit user data.
 *
 * @package B2BSalesKit
 * @subpackage Core
 * @since 1.16.0
 */

namespace B2BSalesKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy tools registration.
 */
class B2BSK_Privacy {

	/**
	 * Register WP privacy hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['b2b-sales-kit'] = array(
			'exporter'              => __( 'B2B Sales Kit', 'b2b-sales-kit' ),
			'callback'          => array( __CLASS__, 'export_user_data' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['b2b-sales-kit'] = array(
			'exporter'              => __( 'B2B Sales Kit', 'b2b-sales-kit' ),
			'callback'          => array( __CLASS__, 'erase_user_data' ),
		);
		return $erasers;
	}

	/**
	 * User meta keys owned by this plugin.
	 *
	 * @return string[]
	 */
	private static function meta_keys() {
		return array(
			'_b2bsk_is_b2b',
			'_b2bsk_group_id',
			'_b2bsk_customergroup',
			'_b2bsk_account_type',
			'_b2bsk_parent_account_id',
			'_b2bsk_enrollment_id',
			'_b2bsk_account_approved',
			'_b2bsk_registration_role',
			'_b2bsk_registration_role_id',
			'_b2bsk_total_spent_cache',
		);
	}

	/**
	 * Export callback.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array
	 */
	public static function export_user_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );
		$data_to_export = array();

		if ( $user ) {
			$item = array();
			foreach ( self::meta_keys() as $key ) {
				$value = get_user_meta( $user->ID, $key, true );
				if ( '' === $value || null === $value ) {
					continue;
				}
				$item[] = array(
					'name'  => $key,
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}

			foreach ( self::enrollment_export_data( $user->ID, $email_address ) as $enrollment_item ) {
				$item[] = $enrollment_item;
			}

			// Custom field values stored as _b2bsk_field_*.
			$all_meta = get_user_meta( $user->ID );
			foreach ( $all_meta as $meta_key => $values ) {
				if ( 0 === strpos( $meta_key, '_b2bsk_field_' ) ) {
					$item[] = array(
						'name'  => $meta_key,
						'value' => isset( $values[0] ) ? (string) $values[0] : '',
					);
				}
			}

			if ( ! empty( $item ) ) {
				$data_to_export[] = array(
					'group_id'          => 'b2b-sales-kit',
					'group_label'       => __( 'B2B Sales Kit', 'b2b-sales-kit' ),
					'group_description' => __( 'B2B account, group, enrollment, and custom field data.', 'b2b-sales-kit' ),
					'item_id'           => 'b2bsk-user-' . $user->ID,
					'data'              => $item,
				);
			}
		}

		return array(
			'data' => $data_to_export,
			'done' => true,
		);
	}

	/**
	 * Erase callback.
	 *
	 * @param string $email_address Email.
	 * @param int    $page          Page.
	 * @return array
	 */
	public static function erase_user_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );
		$items_removed  = false;
		$items_retained = false;

		if ( $user ) {
			foreach ( self::meta_keys() as $key ) {
				if ( delete_user_meta( $user->ID, $key ) ) {
					$items_removed = true;
				}
			}
			if ( self::erase_enrollment_data( $user->ID, $email_address ) ) {
				$items_removed = true;
			}

			$all_meta = get_user_meta( $user->ID );
			foreach ( array_keys( $all_meta ) as $meta_key ) {
				if ( 0 === strpos( $meta_key, '_b2bsk_field_' ) ) {
					if ( delete_user_meta( $user->ID, $meta_key ) ) {
						$items_removed = true;
					}
				}
			}
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => $items_retained,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Export enrollment records associated with a user or their email.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email_address Email address.
	 * @return array
	 */
	private static function enrollment_export_data( $user_id, $email_address ) {
		$repository = '\\B2BSalesKit\\Modules\\Subaccounts\\B2BSK_Enrollment_Repository';
		if ( ! class_exists( $repository ) ) {
			return array();
		}
		global $wpdb;
		$enrollments_table = $repository::enrollments_table();
		$redemptions_table = $repository::redemptions_table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $enrollments_table ) ) ) !== $enrollments_table || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $redemptions_table ) ) ) !== $redemptions_table ) {
			return array();
		}
		$email_hash = $repository::hash_email( $email_address );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, mode, status, target_email_hint, created_at, expires_at FROM {$enrollments_table} WHERE parent_user_id = %d OR target_email_hash = %s", absint( $user_id ), $email_hash ) );
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array( 'name' => 'enrollment ' . absint( $row->id ), 'value' => sprintf( '%s / %s / %s / %s', $row->mode, $row->status, $row->created_at, $row->expires_at ) );
			if ( ! empty( $row->target_email_hint ) ) {
				$items[] = array( 'name' => 'enrollment target hint ' . absint( $row->id ), 'value' => $row->target_email_hint );
			}
		}
		$redemptions = $wpdb->get_results( $wpdb->prepare( "SELECT id, enrollment_id, status, created_at, completed_at FROM {$redemptions_table} WHERE child_user_id = %d OR parent_user_id = %d OR email_hash = %s", absint( $user_id ), absint( $user_id ), $email_hash ) );
		foreach ( $redemptions as $row ) {
			$items[] = array( 'name' => 'enrollment redemption ' . absint( $row->id ), 'value' => sprintf( 'enrollment %d / %s / %s / %s', absint( $row->enrollment_id ), $row->status, $row->created_at, $row->completed_at ) );
		}
		return $items;
	}

	/**
	 * Remove or redact enrollment records associated with a user or email.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email_address Email address.
	 * @return bool
	 */
	private static function erase_enrollment_data( $user_id, $email_address ) {
		$repository = '\\B2BSalesKit\\Modules\\Subaccounts\\B2BSK_Enrollment_Repository';
		if ( ! class_exists( $repository ) ) {
			return false;
		}
		global $wpdb;
		$enrollments_table = $repository::enrollments_table();
		$redemptions_table = $repository::redemptions_table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $enrollments_table ) ) ) !== $enrollments_table || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $redemptions_table ) ) ) !== $redemptions_table ) {
			return false;
		}
		$email_hash = $repository::hash_email( $email_address );
		$owned_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$enrollments_table} WHERE parent_user_id = %d", absint( $user_id ) ) );
		$changed = false;
		foreach ( $owned_ids as $enrollment_id ) {
			if ( $wpdb->query( $wpdb->prepare( "DELETE FROM {$redemptions_table} WHERE enrollment_id = %d", absint( $enrollment_id ) ) ) ) {
				$changed = true;
			}
		}
		if ( $wpdb->query( $wpdb->prepare( "DELETE FROM {$enrollments_table} WHERE parent_user_id = %d", absint( $user_id ) ) ) ) {
			$changed = true;
		}
		if ( $wpdb->query( $wpdb->prepare( "DELETE FROM {$redemptions_table} WHERE child_user_id = %d OR parent_user_id = %d OR email_hash = %s", absint( $user_id ), absint( $user_id ), $email_hash ) ) ) {
			$changed = true;
		}
		if ( $wpdb->query( $wpdb->prepare( "UPDATE {$enrollments_table} SET target_email_hash = '', target_email_hint = '' WHERE target_email_hash = %s", $email_hash ) ) ) {
			$changed = true;
		}
		return $changed;
	}
}

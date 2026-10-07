<?php
/**
 * Visibility Policy (canonical evaluation layer)
 *
 * Provides a single place to evaluate product visibility for a given context,
 * and to apply admin visibility changes (Model B allowlist + denylist).
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility/API
 */

namespace B2BSalesKit\Modules\Visibility\API;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visibility policy service.
 */
class Visibility_Policy {

	public const VISIBLE_GLOBAL   = 'VISIBLE_GLOBAL';
	public const VISIBLE_EXPLICIT = 'VISIBLE_EXPLICIT';
	public const HIDDEN_EXPLICIT  = 'HIDDEN_EXPLICIT';
	public const HIDDEN_IMPLICIT  = 'HIDDEN_IMPLICIT';
	public const HIDDEN_CATEGORY  = 'HIDDEN_CATEGORY';

	/**
	 * Get a visibility state for a product in a given context.
	 *
	 * Note: `$context_type` is required to avoid ambiguity between user IDs and group IDs.
	 *
	 * @param int          $product_id   Product ID.
	 * @param string|int   $context_id   Context identifier (group ID, 'b2c', or user ID).
	 * @param string       $context_type 'group' or 'user'.
	 * @return string One of the Visibility_Policy::* constants.
	 */
	public function get_visibility_state( $product_id, $context_id, $context_type = 'group' ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return self::HIDDEN_EXPLICIT;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return self::HIDDEN_EXPLICIT;
		}

		if ( 'user' === $context_type ) {
			return $this->get_visibility_state_for_user( $product_id, absint( $context_id ) );
		}

		return $this->get_visibility_state_for_group( $product_id, $context_id );
	}

	/**
	 * Explain why a product is visible/hidden for a given context.
	 *
	 * @param int        $product_id Product ID.
	 * @param string|int $context_id Context ID.
	 * @param string     $context_type 'group'|'user'.
	 * @return array{state:string,reasons:array<string,mixed>,context:array<string,mixed>}
	 */
	public function explain_visibility( $product_id, $context_id, $context_type = 'group' ) {
		$state = $this->get_visibility_state( $product_id, $context_id, $context_type );

		$reasons = array();
		$context = array(
			'type' => $context_type,
			'id'   => $context_id,
		);

		// Best-effort reason extraction (kept lightweight for admin inspector).
		if ( self::HIDDEN_CATEGORY === $state ) {
			$reasons[] = 'category_restriction';
		} elseif ( self::HIDDEN_IMPLICIT === $state ) {
			$reasons[] = 'allowlist_implicit';
		} elseif ( self::HIDDEN_EXPLICIT === $state ) {
			$b2b_only = get_post_meta( $product_id, '_b2bsk_b2b_only', true );
			$b2c_only = get_post_meta( $product_id, '_b2bsk_b2c_only', true );
			if ( 'user' === $context_type ) {
				$user_id = absint( $context_id );
				$is_b2b  = $user_id ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
				if ( ! $user_id && 'yes' === $b2b_only ) {
					$reasons[] = '_b2bsk_b2b_only';
				} elseif ( $is_b2b && 'yes' === $b2c_only ) {
					$reasons[] = '_b2bsk_b2c_only';
				} elseif ( ! $is_b2b && 'yes' === $b2b_only ) {
					$reasons[] = '_b2bsk_b2b_only';
				}
			} else {
				$group_token = $this->normalize_group_token( $context_id );
				if ( 'b2c' === $group_token && 'yes' === $b2b_only ) {
					$reasons[] = '_b2bsk_b2b_only';
				} elseif ( 'b2c' !== $group_token && 'yes' === $b2c_only ) {
					$reasons[] = '_b2bsk_b2c_only';
				} else {
					$mode = $this->get_group_visibility_mode( $product_id );
					if ( 'denylist' === $mode ) {
						$reasons[] = 'denylist_hit';
					} else {
						$reasons[] = 'explicit_hide';
					}
				}
			}
		} else {
			$reasons[] = 'default_visible';
		}

		return array(
			'state'   => $state,
			'reasons' => $reasons,
			'context' => $context,
		);
	}

	/**
	 * Convenience: is product visible to a group context.
	 *
	 * @param int        $product_id Product ID.
	 * @param string|int $group_id Group ID or 'b2c'.
	 * @return bool
	 */
	public function is_visible_to_group( $product_id, $group_id ) {
		$state = $this->get_visibility_state( $product_id, $group_id, 'group' );
		return in_array( $state, array( self::VISIBLE_GLOBAL, self::VISIBLE_EXPLICIT ), true );
	}

	/**
	 * Convenience: is product visible to a user context.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id User ID (0 = current user).
	 * @return bool
	 */
	public function is_visible_to_user( $product_id, $user_id = 0 ) {
		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		$state   = $this->get_visibility_state( $product_id, $user_id, 'user' );
		return in_array( $state, array( self::VISIBLE_GLOBAL, self::VISIBLE_EXPLICIT ), true );
	}

	/**
	 * Apply an admin visibility change for a product + group context.
	 *
	 * This is intentionally simple (no tri-state UI yet):
	 * - 'hide' makes the product hidden for that group
	 * - 'show' makes the product visible for that group
	 *
	 * @param int        $product_id Product ID.
	 * @param string|int $group_id Group ID or 'b2c'.
	 * @param string     $action 'hide'|'show'.
	 * @return void
	 */
	public function apply_admin_group_visibility_change( $product_id, $group_id, $action ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return;
		}

		$group_token = $this->normalize_group_token( $group_id );
		$mode        = $this->get_group_visibility_mode( $product_id );

		$allowed = get_post_meta( $product_id, '_b2bsk_allowed_groups', true );
		$allowed = is_array( $allowed ) ? $allowed : array();

		$hidden = get_post_meta( $product_id, '_b2bsk_hidden_groups', true );
		$hidden = is_array( $hidden ) ? $hidden : array();

		if ( 'show' === $action ) {
			if ( 'denylist' === $mode ) {
				$hidden = array_values( array_diff( $hidden, array( $group_token ) ) );
				if ( empty( $hidden ) ) {
					delete_post_meta( $product_id, '_b2bsk_hidden_groups' );
					delete_post_meta( $product_id, '_b2bsk_group_visibility_mode' );
				} else {
					update_post_meta( $product_id, '_b2bsk_hidden_groups', $hidden );
				}
			} elseif ( 'allowlist' === $mode ) {
				if ( ! in_array( $group_token, $allowed, true ) ) {
					$allowed[] = $group_token;
					update_post_meta( $product_id, '_b2bsk_allowed_groups', array_values( $allowed ) );
				}
				update_post_meta( $product_id, '_b2bsk_group_visibility_mode', 'allowlist' );
			}
		} elseif ( 'hide' === $action ) {
			if ( 'allowlist' === $mode ) {
				$allowed = array_values( array_diff( $allowed, array( $group_token ) ) );
				update_post_meta( $product_id, '_b2bsk_allowed_groups', $allowed );
				update_post_meta( $product_id, '_b2bsk_group_visibility_mode', 'allowlist' );
			} else {
				if ( ! in_array( $group_token, $hidden, true ) ) {
					$hidden[] = $group_token;
					update_post_meta( $product_id, '_b2bsk_hidden_groups', array_values( $hidden ) );
				}
				update_post_meta( $product_id, '_b2bsk_group_visibility_mode', 'denylist' );
			}
		}
	}

	/**
	 * Clear visibility-related cache for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function clear_cache_for_product( $product_id ) {
		/**
		 * We intentionally delegate to the visibility module's cache clearing,
		 * which deletes by pattern, so we don't drift on key names.
		 */
		$visibility_module = function_exists( 'b2bsk' ) ? b2bsk()->get_core()->get_module( 'visibility' ) : null;
		if ( $visibility_module && method_exists( $visibility_module, 'clear_all_visibility_cache' ) ) {
			$visibility_module->clear_all_visibility_cache();
		}
	}

	/**
	 * Normalize group token for array membership checks.
	 *
	 * @param string|int $group_id Group ID or 'b2c'.
	 * @return string
	 */
	private function normalize_group_token( $group_id ) {
		if ( 'b2c' === $group_id || 'b2c' === (string) $group_id ) {
			return 'b2c';
		}
		return (string) absint( $group_id );
	}

	/**
	 * Get effective group visibility mode for a product.
	 *
	 * Legacy compatibility:
	 * - if mode is empty but allowlist meta is non-empty => allowlist
	 * - if mode is empty but hidden_groups meta is non-empty => denylist
	 * - else inherit
	 *
	 * @param int $product_id Product ID.
	 * @return string 'inherit'|'allowlist'|'denylist'
	 */
	private function get_group_visibility_mode( $product_id ) {
		$mode = get_post_meta( $product_id, '_b2bsk_group_visibility_mode', true );
		if ( in_array( $mode, array( 'inherit', 'allowlist', 'denylist' ), true ) ) {
			return $mode;
		}

		$allowed = get_post_meta( $product_id, '_b2bsk_allowed_groups', true );
		$allowed = is_array( $allowed ) ? array_filter( $allowed, 'strlen' ) : array();
		if ( ! empty( $allowed ) ) {
			return 'allowlist';
		}

		$hidden = get_post_meta( $product_id, '_b2bsk_hidden_groups', true );
		$hidden = is_array( $hidden ) ? array_filter( $hidden, 'strlen' ) : array();
		if ( ! empty( $hidden ) ) {
			return 'denylist';
		}

		return 'inherit';
	}

	/**
	 * Get visibility state for a group context (B2B group ID or 'b2c').
	 *
	 * @param int        $product_id Product ID.
	 * @param string|int $group_id Group ID or 'b2c'.
	 * @return string
	 */
	private function get_visibility_state_for_group( $product_id, $group_id ) {
		$group_token = $this->normalize_group_token( $group_id );

		// 1) Strict category inheritance for B2B groups (numeric token).
		if ( 'b2c' !== $group_token ) {
			$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
			foreach ( $categories as $cat_id ) {
				$restricted = get_term_meta( $cat_id, '_b2bsk_restricted_groups', true );
				$restricted = is_array( $restricted ) ? array_map( 'strval', $restricted ) : array();
				if ( in_array( $group_token, $restricted, true ) ) {
					return self::HIDDEN_CATEGORY;
				}
			}
		}

		// 2) B2B/B2C-only flags (B2C virtual group maps to retail users).
		$b2b_only = get_post_meta( $product_id, '_b2bsk_b2b_only', true );
		$b2c_only = get_post_meta( $product_id, '_b2bsk_b2c_only', true );

		if ( 'b2c' === $group_token && 'yes' === $b2b_only ) {
			return self::HIDDEN_EXPLICIT;
		}
		if ( 'b2c' !== $group_token && 'yes' === $b2c_only ) {
			return self::HIDDEN_EXPLICIT;
		}

		// 3) Group mode evaluation (Model B).
		$mode = $this->get_group_visibility_mode( $product_id );

		if ( 'denylist' === $mode ) {
			$hidden = get_post_meta( $product_id, '_b2bsk_hidden_groups', true );
			$hidden = is_array( $hidden ) ? array_map( 'strval', array_filter( $hidden, 'strlen' ) ) : array();

			return in_array( $group_token, $hidden, true ) ? self::HIDDEN_EXPLICIT : self::VISIBLE_GLOBAL;
		}

		if ( 'allowlist' === $mode ) {
			$allowed = get_post_meta( $product_id, '_b2bsk_allowed_groups', true );
			$allowed = is_array( $allowed ) ? array_map( 'strval', array_filter( $allowed, 'strlen' ) ) : array();

			if ( empty( $allowed ) ) {
				return self::HIDDEN_IMPLICIT;
			}

			return in_array( $group_token, $allowed, true ) ? self::VISIBLE_EXPLICIT : self::HIDDEN_IMPLICIT;
		}

		return self::VISIBLE_GLOBAL;
	}

	/**
	 * Get visibility state for a user context.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id User ID (0 = guest/current).
	 * @return string
	 */
	private function get_visibility_state_for_user( $product_id, $user_id ) {
		$user_id = absint( $user_id );

		// Treat unapproved users as guests for visibility decisions (existing behavior).
		$is_approved = $user_id ? B2BSK_Helper::is_approved( $user_id ) : false;
		if ( $user_id && ! $is_approved ) {
			$user_id = 0;
		}

		$is_b2b = $user_id ? B2BSK_Helper::is_b2b_user( $user_id ) : false;

		// B2B/B2C-only flags.
		$b2b_only = get_post_meta( $product_id, '_b2bsk_b2b_only', true );
		$b2c_only = get_post_meta( $product_id, '_b2bsk_b2c_only', true );

		if ( ! $user_id ) { // guest
			if ( 'yes' === $b2b_only ) {
				return self::HIDDEN_EXPLICIT;
			}
		} else {
			if ( $is_b2b && 'yes' === $b2c_only ) {
				return self::HIDDEN_EXPLICIT;
			}
			if ( ! $is_b2b && 'yes' === $b2b_only ) {
				return self::HIDDEN_EXPLICIT;
			}
		}

		// Group-based restrictions:
		// - B2B: use numeric group id
		// - B2C + guests: use virtual 'b2c' token
		$group_token = 'b2c';
		if ( $is_b2b && $user_id ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
			$group_token = $group_id ? (string) absint( $group_id ) : 'b2c';
		}

		$group_state = $this->get_visibility_state_for_group( $product_id, $group_token );
		if ( ! in_array( $group_state, array( self::VISIBLE_GLOBAL, self::VISIBLE_EXPLICIT ), true ) ) {
			return $group_state;
		}

		// Guest restricted categories (global option), applied to guests/unapproved.
		if ( ! $user_id ) {
			$settings = get_option( 'b2b_sales_kit_visibility_settings', array() );
			if ( ! empty( $settings['enable_guest_restrictions'] ) ) {
				$restricted_categories = get_option( 'b2b_sales_kit_guest_restricted_categories', array() );
				$product_categories    = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( ! empty( $restricted_categories ) && ! empty( $product_categories ) ) {
					if ( ! empty( array_intersect( $product_categories, $restricted_categories ) ) ) {
						return self::HIDDEN_CATEGORY;
					}
				}
			}
		}

		return self::VISIBLE_GLOBAL;
	}
}

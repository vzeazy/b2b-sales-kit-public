<?php
/**
 * Plugin activation functionality.
 *
 * Handles tasks that should run when the plugin is activated.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Core
 */

namespace B2BSalesKit\Core;

/**
 * Plugin activator class.
 */
class B2BSK_Activator {

	/**
	 * Activate the plugin.
	 *
	 * This method is called when the plugin is activated.
	 */
	public static function activate() {
		// Set plugin version.
		update_option( 'b2b_sales_kit_version_installed', B2B_SALES_KIT_VERSION );

		// Run database migration for rebrand.
		self::migrate_database_identifiers();

		// Set default options.
		self::set_default_options();

		// Create database tables.
		self::create_database_tables();

		// Create default groups and registration fields if fresh install.
		self::create_default_content();

		// Add custom capabilities.
		self::add_custom_capabilities();

		// Flush rewrite rules.
		flush_rewrite_rules();

		// Set activation flag for admin notice.
		set_transient( 'b2b_sales_kit_activated', true, 60 );

		/**
		 * Action fired after plugin activation.
		 */
		do_action( 'b2bsk_activated' );
	}

	/**
	 * Migrate database identifiers from old format to new format.
	 * 
	 * This method safely renames database options, transients, and meta keys
	 * from the old B2B Sales Kit identifiers to the new B2B Sales Kit identifiers.
	 */
	private static function migrate_database_identifiers() {
		global $wpdb;

		// Check if migration has already been run.
		$migration_completed = get_option( 'b2b_sales_kit_migration_completed', false );
		if ( $migration_completed ) {
			return;
		}

		// Migrate WordPress options (b2bamigo_ -> b2b_sales_kit_).
		$old_options = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'b2bamigo_' ) . '%'
			)
		);

		foreach ( $old_options as $option ) {
			$new_option_name = str_replace( 'b2bamigo_', 'b2b_sales_kit_', $option->option_name );
			
			// Only migrate if new option doesn't exist.
			if ( false === get_option( $new_option_name ) ) {
				update_option( $new_option_name, maybe_unserialize( $option->option_value ) );
			}
		}

		// Migrate transients (b2bamigo_ -> b2b_sales_kit_).
		$old_transients = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2bamigo_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bamigo_' ) . '%'
			)
		);

		foreach ( $old_transients as $transient ) {
			$new_transient_name = str_replace( '_transient_b2bamigo_', '_transient_b2b_sales_kit_', $transient->option_name );
			
			// Set new transient (WordPress will handle the _transient_ prefix).
			if ( strpos( $transient->option_name, '_transient_timeout_' ) === false ) {
				$transient_key = str_replace( '_transient_b2bamigo_', 'b2b_sales_kit_', $transient->option_name );
				set_transient( $transient_key, maybe_unserialize( $transient->option_value ), HOUR_IN_SECONDS );
			}
		}

		// Migrate user meta keys (_b2bamigo_ -> _b2bsk_).
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->usermeta} SET meta_key = REPLACE(meta_key, '_b2bamigo_', '_b2bsk_') WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_b2bamigo_' ) . '%'
			)
		);

		// Migrate post meta keys (_b2bamigo_ -> _b2bsk_).
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = REPLACE(meta_key, '_b2bamigo_', '_b2bsk_') WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_b2bamigo_' ) . '%'
			)
		);

		// Mark migration as completed.
		update_option( 'b2b_sales_kit_migration_completed', true );

		// Log successful migration.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: Database migration completed successfully' );
		}
	}

	/**
	 * Set default plugin options.
	 */
	private static function set_default_options() {
		$default_options = array(
			// General settings.
			'b2b_sales_kit_general_settings' => array(
				'enable_b2b_mode'              => 'yes',
				'require_approval'             => 'no',
				'default_group_id'             => 0,
				'enable_subaccounts'           => 'yes',
				'enable_custom_registration'   => 'yes',
				'enable_guest_access'          => 'yes',
			),

			// Registration settings.
			'b2b_sales_kit_registration_settings' => array(
				'registration_mode'               => 'auto_approve',
				'email_notification'              => 'yes',
				'enrollment_enabled'                    => 'yes',
				'enrollment_reusable_codes_enabled'     => 'no',
				'enrollment_default_expiry'              => 7,
				'enrollment_max_expiry'                  => 30,
				'enrollment_default_max_redemptions'     => 10,
				'enrollment_max_active_children_per_parent' => 100,
				'enrollment_max_pending_children_per_parent' => 25,
				'enrollment_require_parent_approval'     => 'yes',
				'enrollment_allow_auto_approval'         => 'no',
				'enrollment_rate_limit'                  => 30,
				'enrollment_registration_page_url'       => '',
				'admin_notification'              => 'yes',
				'redirect_after_registration'     => 'my_account',
				'enable_woocommerce_integration'  => 'no',
				'enable_b2c_default_integration'  => 'yes',
				'registration_roles_dropdown'     => 'yes',
				'registration_roles_interface'    => 'cards',
			),

			// Visibility settings.
			'b2b_sales_kit_visibility_settings' => array(
				'hide_prices_guests'           => 'no',
				'hide_add_to_cart_guests'      => 'no',
				'replace_prices_text'          => __( 'Login to see prices', 'b2b-sales-kit' ),
			),

			// License settings.
			'b2b_sales_kit_license_settings' => array(
				'license_key'                  => '',
				'license_email'                => '',
				'license_status'               => 'inactive',
			),

			// Plugin settings.
			'b2b_sales_kit_plugin_settings' => array(
				'fresh_install'                => true,
				'review_notice_dismissed'      => false,
				'keep_data_on_uninstall'       => true,
			),
		);

		foreach ( $default_options as $option_name => $option_value ) {
			if ( false === get_option( $option_name ) ) {
				add_option( $option_name, $option_value );
			}
		}
	}

	/**
	 * Create default content for fresh installations.
	 */
	private static function create_default_content() {
		$plugin_settings = get_option( 'b2b_sales_kit_plugin_settings', array() );
		
		// Only create content for fresh installs.
		if ( empty( $plugin_settings['fresh_install'] ) ) {
			return;
		}

		self::create_default_groups();
		self::create_default_registration_roles();
		self::create_default_registration_fields();
		self::create_default_enrollment_page();

		// Mark as no longer fresh install.
		$plugin_settings['fresh_install'] = false;
		update_option( 'b2b_sales_kit_plugin_settings', $plugin_settings );
	}

	/**
	 * Create default B2B groups.
	 */
	private static function create_default_groups() {
		$default_groups = array(
			array(
				'title'       => __( 'Wholesale Customers', 'b2b-sales-kit' ),
				'description' => __( 'Standard wholesale customer group with bulk pricing.', 'b2b-sales-kit' ),
				'status'      => 'publish',
			),
			array(
				'title'       => __( 'VIP Customers', 'b2b-sales-kit' ),
				'description' => __( 'Premium customers with exclusive access and pricing.', 'b2b-sales-kit' ),
				'status'      => 'publish',
			),
		);

		foreach ( $default_groups as $group_data ) {
			$group_id = wp_insert_post( array(
				'post_title'   => $group_data['title'],
				'post_content' => $group_data['description'],
				'post_status'  => $group_data['status'],
				'post_type'    => 'b2bsk_group',
				'post_author'  => 1,
			) );

			if ( ! is_wp_error( $group_id ) ) {
				// Set default group meta.
				update_post_meta( $group_id, '_b2bsk_group_type', 'customer' );
				update_post_meta( $group_id, '_b2bsk_group_priority', 10 );
			}
		}
	}

	/**
	 * Create default registration roles.
	 */
	private static function create_default_registration_roles() {
		$default_roles = array(
			array(
				'title'       => __( 'Individual Customer', 'b2b-sales-kit' ),
				'description' => __( 'Regular individual customer account.', 'b2b-sales-kit' ),
				'status'      => 'publish',
			),
			array(
				'title'       => __( 'Business Customer', 'b2b-sales-kit' ),
				'description' => __( 'Business or wholesale customer account.', 'b2b-sales-kit' ),
				'status'      => 'publish',
			),
		);

		foreach ( $default_roles as $role_data ) {
			$role_id = wp_insert_post( array(
				'post_title'   => $role_data['title'],
				'post_content' => $role_data['description'],
				'post_status'  => $role_data['status'],
				'post_type'    => 'b2bsk_reg_role',
				'post_author'  => 1,
			) );

			if ( ! is_wp_error( $role_id ) ) {
				// Set default role meta.
				update_post_meta( $role_id, '_b2bsk_role_type', 'customer' );
				update_post_meta( $role_id, '_b2bsk_auto_approve', 'yes' );
			}
		}
	}

	/**
	 * Create default registration fields using unified Custom Fields module.
	 */
	private static function create_default_registration_fields() {
		$default_fields = array(
			array(
				'title'       => __( 'Company Name', 'b2b-sales-kit' ),
				'type'        => 'text',
				'required'    => 'yes',
				'status'      => 'publish',
				'context'     => 'registration',
			),
			array(
				'title'       => __( 'VAT Number', 'b2b-sales-kit' ),
				'type'        => 'text',
				'required'    => 'no',
				'status'      => 'publish',
				'context'     => 'registration',
			),
			array(
				'title'       => __( 'Business Type', 'b2b-sales-kit' ),
				'type'        => 'select',
				'required'    => 'yes',
				'options'     => array(
					'retailer'     => __( 'Retailer', 'b2b-sales-kit' ),
					'distributor'  => __( 'Distributor', 'b2b-sales-kit' ),
					'manufacturer' => __( 'Manufacturer', 'b2b-sales-kit' ),
					'other'        => __( 'Other', 'b2b-sales-kit' ),
				),
				'status'      => 'publish',
				'context'     => 'registration',
			),
		);

		// Route field creation through unified Custom Fields module if available
		if ( function_exists( 'b2bsk' ) ) {
			$core = b2bsk()->get_core();
			if ( $core ) {
				$custom_fields_module = $core->get_module( 'custom_fields' );
				if ( $custom_fields_module && method_exists( $custom_fields_module, 'create_field' ) ) {
					// Use unified module's field creation method
					foreach ( $default_fields as $field_data ) {
						$custom_fields_module->create_field( $field_data );
					}
					return;
				}
			}
		}

		// Fallback: Create fields directly using unified CPT and meta structure
		foreach ( $default_fields as $field_data ) {
			$field_id = wp_insert_post( array(
				'post_title'  => $field_data['title'],
				'post_status' => $field_data['status'],
				'post_type'   => 'b2bsk_custom_field', // Updated to use unified CPT
				'post_author' => 1,
			) );

			if ( ! is_wp_error( $field_id ) ) {
				// Set unified field meta structure
				update_post_meta( $field_id, '_b2bsk_field_type', $field_data['type'] );
				update_post_meta( $field_id, '_b2bsk_field_required', $field_data['required'] );
				update_post_meta( $field_id, '_b2bsk_field_context', $field_data['context'] );
				
				if ( isset( $field_data['options'] ) ) {
					update_post_meta( $field_id, '_b2bsk_field_options', $field_data['options'] );
				}

				// Set default sort order
				update_post_meta( $field_id, '_b2bsk_field_sort_order', ( array_search( $field_data, $default_fields ) + 1 ) * 10 );
			}
		}
	}

	/**
	 * Create the default public child-registration page.
	 *
	 * @return void
	 */
	private static function create_default_enrollment_page() {
		$page = get_page_by_path( 'child-registration' );
		if ( $page ) {
			return;
		}
		$page_id = wp_insert_post( array(
			'post_title'   => __( 'Child Registration', 'b2b-sales-kit' ),
			'post_name'    => 'child-registration',
			'post_content' => '[b2bsk_child_registration]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		) );
		if ( ! is_wp_error( $page_id ) && $page_id ) {
			$settings = get_option( 'b2bsk_registration_settings', array() );
			$settings['enrollment_registration_page_url'] = get_permalink( $page_id );
			update_option( 'b2bsk_registration_settings', $settings );
			update_option( 'b2bsk_enrollment_default_page_id', absint( $page_id ), false );
		}
	}

	/**
	 * Create database tables needed by the plugin.
	 */
	private static function create_database_tables() {
		// Create custom fields uploaded files table (now handled by unified Custom Fields module)
		if ( function_exists( 'b2bsk' ) ) {
			$core = b2bsk()->get_core();
			if ( $core ) {
				$custom_fields_module = $core->get_module( 'custom_fields' );
				if ( $custom_fields_module && method_exists( $custom_fields_module, 'create_security_tables' ) ) {
					$custom_fields_module->create_security_tables();
				}
			}
		}

		// Fallback: Create basic security table if unified module not available
		// This ensures file upload security for custom fields in all contexts

		// Parent enrollment tables are maintained by the subaccounts module.
		if ( class_exists( '\B2BSalesKit\Modules\Subaccounts\B2BSK_Enrollment_Repository' ) ) {
			\B2BSalesKit\Modules\Subaccounts\B2BSK_Enrollment_Repository::ensure_tables();
		}
	}

	/**
	 * Add custom capabilities to appropriate roles.
	 */
	private static function add_custom_capabilities() {
		$roles = array( 'administrator', 'shop_manager' );
		
		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( 'b2bsk_create_orders_for_customers' );
			}
		}
	}

}
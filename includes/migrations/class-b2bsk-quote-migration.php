<?php
/**
 * Quote Request Migration
 *
 * Handles migration from conversation-based quotes to standalone quote request CPT.
 * This migration runs once when the plugin is updated to the new architecture.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Migrations
 */

namespace B2BSalesKit\Migrations;

/**
 * Quote migration class.
 */
class B2BSK_Quote_Migration {

	/**
	 * Migration version.
	 */
	const MIGRATION_VERSION = '2.0.0';

	/**
	 * Option key for tracking migration status.
	 */
	const MIGRATION_OPTION = 'b2bsk_quote_migration_status';

	/**
	 * Initialize migration checks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'maybe_run_migration' ) );
		add_action( 'wp_ajax_b2b_sales_kit_run_quote_migration', array( __CLASS__, 'ajax_run_migration' ) );
	}

	/**
	 * Check if migration should run.
	 */
	public static function maybe_run_migration() {
		// Only run for administrators
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$migration_status = get_option( self::MIGRATION_OPTION, array() );
		$current_version = $migration_status['version'] ?? '';

		// Check if migration is needed
		if ( version_compare( $current_version, self::MIGRATION_VERSION, '<' ) ) {
			// Show admin notice for manual migration
			add_action( 'admin_notices', array( __CLASS__, 'migration_notice' ) );
		}
	}

	/**
	 * Display migration notice.
	 */
	public static function migration_notice() {
		$quotes_to_migrate = self::count_quotes_to_migrate();
		
		if ( $quotes_to_migrate === 0 ) {
			// No quotes to migrate, mark as complete
			self::mark_migration_complete();
			return;
		}

		?>
		<div class="notice notice-warning">
			<h3><?php esc_html_e( 'B2B Sales Kit Quote System Migration Required', 'b2b-sales-kit' ); ?></h3>
			<p>
				<?php 
				printf(
					esc_html__( 'B2B Sales Kit has been updated with a new standalone quote system. We found %d quote request(s) that need to be migrated from the old conversation system.', 'b2b-sales-kit' ),
					$quotes_to_migrate
				);
				?>
			</p>
			<p>
				<strong><?php esc_html_e( 'Important:', 'b2b-sales-kit' ); ?></strong>
				<?php esc_html_e( 'Please backup your database before running this migration. The migration will convert quote requests to the new system and preserve all data.', 'b2b-sales-kit' ); ?>
			</p>
			<p>
				<button type="button" id="run-quote-migration" class="button button-primary">
					<?php esc_html_e( 'Run Migration', 'b2b-sales-kit' ); ?>
				</button>
				<button type="button" id="skip-migration" class="button button-secondary">
					<?php esc_html_e( 'Skip (Advanced Users Only)', 'b2b-sales-kit' ); ?>
				</button>
			</p>
			<div id="migration-progress" style="display: none;">
				<p><?php esc_html_e( 'Migration in progress...', 'b2b-sales-kit' ); ?></p>
				<div style="background: #f1f1f1; border: 1px solid #ddd; height: 20px; border-radius: 3px;">
					<div id="migration-bar" style="background: #00a32a; height: 100%; width: 0%; border-radius: 3px; transition: width 0.3s;"></div>
				</div>
				<div id="migration-status"></div>
			</div>
		</div>

		<script>
		jQuery(document).ready(function($) {
			$('#run-quote-migration').on('click', function() {
				if (!confirm('<?php echo esc_js( __( 'Are you sure you want to run the migration? Please ensure you have backed up your database.', 'b2b-sales-kit' ) ); ?>')) {
					return;
				}
				
				$(this).prop('disabled', true);
				$('#migration-progress').show();
				runMigration();
			});

			$('#skip-migration').on('click', function() {
				if (confirm('<?php echo esc_js( __( 'Are you sure you want to skip the migration? Quote requests will not be migrated to the new system.', 'b2b-sales-kit' ) ); ?>')) {
					$.post(ajaxurl, {
						action: 'b2bsk_run_quote_migration',
						skip: true,
						nonce: '<?php echo wp_create_nonce( 'b2bsk_migration' ); ?>'
					}, function(response) {
						if (response.success) {
							location.reload();
						}
					});
				}
			});

			function runMigration() {
				$.post(ajaxurl, {
					action: 'b2bsk_run_quote_migration',
					nonce: '<?php echo wp_create_nonce( 'b2bsk_migration' ); ?>'
				}, function(response) {
					if (response.success) {
						$('#migration-bar').css('width', '100%');
						$('#migration-status').html('<strong style="color: green;"><?php echo esc_js( __( 'Migration completed successfully!', 'b2b-sales-kit' ) ); ?></strong>');
						setTimeout(function() {
							location.reload();
						}, 2000);
					} else {
						$('#migration-status').html('<strong style="color: red;">' + response.data.message + '</strong>');
						$('#run-quote-migration').prop('disabled', false);
					}
				}).fail(function() {
					$('#migration-status').html('<strong style="color: red;"><?php echo esc_js( __( 'Migration failed. Please try again or contact support.', 'b2b-sales-kit' ) ); ?></strong>');
					$('#run-quote-migration').prop('disabled', false);
				});
			}
		});
		</script>
		<?php
	}

	/**
	 * Handle AJAX migration request.
	 */
	public static function ajax_run_migration() {
		// Verify nonce and permissions
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_migration' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		// Handle skip request
		if ( ! empty( $_POST['skip'] ) ) {
			self::mark_migration_complete( true );
			wp_send_json_success( array( 'message' => __( 'Migration skipped.', 'b2b-sales-kit' ) ) );
		}

		try {
			// Run the migration
			$result = self::run_migration();
			
			if ( $result['success'] ) {
				self::mark_migration_complete();
				wp_send_json_success( $result );
			} else {
				wp_send_json_error( $result );
			}
		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Run the actual migration.
	 *
	 * @return array Migration result.
	 */
	public static function run_migration() {
		global $wpdb;

		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/modules/quotes/class-b2bsk-quote-request-cpt.php';

		// Get all conversation posts that are quote requests
		$quote_conversations = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => '_b2bsk_conversation_type',
					'value' => 'quote_request',
				),
			),
		) );

		if ( empty( $quote_conversations ) ) {
			return array(
				'success' => true,
				'message' => __( 'No quote requests found to migrate.', 'b2b-sales-kit' ),
				'migrated' => 0,
			);
		}

		$migrated_count = 0;
		$errors = array();

		foreach ( $quote_conversations as $conversation ) {
			try {
				$quote_id = self::migrate_quote_conversation( $conversation );
				if ( $quote_id ) {
					$migrated_count++;
					
					// Add migration meta to original conversation for reference
					update_post_meta( $conversation->ID, '_b2bsk_migrated_to_quote', $quote_id );
					update_post_meta( $conversation->ID, '_b2bsk_migration_date', current_time( 'mysql' ) );
				}
			} catch ( Exception $e ) {
				$errors[] = sprintf(
					__( 'Failed to migrate conversation #%d: %s', 'b2b-sales-kit' ),
					$conversation->ID,
					$e->getMessage()
				);
			}
		}

		$result = array(
			'success'  => $migrated_count > 0,
			'migrated' => $migrated_count,
			'total'    => count( $quote_conversations ),
		);

		if ( ! empty( $errors ) ) {
			$result['errors'] = $errors;
			$result['message'] = sprintf(
				__( 'Migrated %d of %d quotes. %d errors occurred.', 'b2b-sales-kit' ),
				$migrated_count,
				count( $quote_conversations ),
				count( $errors )
			);
		} else {
			$result['message'] = sprintf(
				__( 'Successfully migrated %d quote requests.', 'b2b-sales-kit' ),
				$migrated_count
			);
		}

		return $result;
	}

	/**
	 * Migrate a single quote conversation to new CPT.
	 *
	 * @param WP_Post $conversation Conversation post.
	 * @return int|false New quote ID or false on failure.
	 */
	private static function migrate_quote_conversation( $conversation ) {
		// Extract conversation meta
		$user_id = get_post_meta( $conversation->ID, '_b2bsk_conversation_user_id', true );
		$user_name = get_post_meta( $conversation->ID, '_b2bsk_conversation_user_name', true );
		$user_email = get_post_meta( $conversation->ID, '_b2bsk_conversation_user_email', true );
		$cart_items = get_post_meta( $conversation->ID, '_b2bsk_conversation_cart_items', true );
		$custom_fields = get_post_meta( $conversation->ID, '_b2bsk_quote_custom_fields_data', true );
		$group_id = get_post_meta( $conversation->ID, '_b2bsk_quote_group', true );
		$conversation_status = get_post_meta( $conversation->ID, '_b2bsk_conversation_status', true );
		$date_created = get_post_meta( $conversation->ID, '_b2bsk_conversation_date_created', true );
		$messages_log = get_post_meta( $conversation->ID, '_b2bsk_messages_log', true );

		// Extract admin response from messages log
		$admin_response = '';
		if ( is_array( $messages_log ) && ! empty( $messages_log ) ) {
			// Find the last admin message
			foreach ( array_reverse( $messages_log ) as $message ) {
				if ( ! empty( $message['is_admin'] ) ) {
					$admin_response = $message['content'];
					break;
				}
			}
		}

		// Map conversation status to quote status
		$quote_status_map = array(
			'new'               => 'pending_review',
			'open'              => 'pending_customer_response',
			'pending_customer'  => 'pending_customer_response',
			'resolved'          => 'accepted',
			'closed'            => 'archived',
		);
		$quote_status = $quote_status_map[ $conversation_status ] ?? 'pending_review';

		// Prepare quote data
		$quote_data = array(
			'user_id'         => $user_id ?: 0,
			'user_name'       => $user_name ?: 'Unknown',
			'user_email'      => $user_email ?: 'unknown@example.com',
			'initial_message' => $conversation->post_content ?: '',
			'items'           => is_array( $cart_items ) ? $cart_items : array(),
			'custom_fields'   => is_array( $custom_fields ) ? $custom_fields : array(),
			'group_id'        => $group_id ?: 0,
		);

		// Create the new quote request
		$quote_id = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::create_quote_request( $quote_data );

		if ( is_wp_error( $quote_id ) ) {
			throw new \Exception( $quote_id->get_error_message() );
		}

		// Update additional meta that's not handled by create_quote_request
		if ( $admin_response ) {
			update_post_meta( $quote_id, '_b2bsk_quote_admin_response', $admin_response );
		}

		// Update status
		\B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::update_quote_request( $quote_id, array(
			'status' => $quote_status,
		) );

		// Preserve dates
		if ( $date_created ) {
			update_post_meta( $quote_id, '_b2bsk_quote_submission_date', $date_created );
		}

		// Update the post date to match original
		wp_update_post( array(
			'ID'        => $quote_id,
			'post_date' => $conversation->post_date,
		) );

		return $quote_id;
	}

	/**
	 * Count quotes that need migration.
	 *
	 * @return int Number of quotes to migrate.
	 */
	private static function count_quotes_to_migrate() {
		$posts = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => '_b2bsk_conversation_type',
					'value' => 'quote_request',
				),
			),
		) );

		return count( $posts );
	}

	/**
	 * Mark migration as complete.
	 *
	 * @param bool $skipped Whether migration was skipped.
	 */
	private static function mark_migration_complete( $skipped = false ) {
		update_option( self::MIGRATION_OPTION, array(
			'version'   => self::MIGRATION_VERSION,
			'completed' => current_time( 'mysql' ),
			'skipped'   => $skipped,
		) );
	}

	/**
	 * Check if migration is complete.
	 *
	 * @return bool Whether migration is complete.
	 */
	public static function is_migration_complete() {
		$migration_status = get_option( self::MIGRATION_OPTION, array() );
		$current_version = $migration_status['version'] ?? '';
		
		return version_compare( $current_version, self::MIGRATION_VERSION, '>=' );
	}

	/**
	 * Cleanup old conversation data (manual process).
	 * 
	 * This method should only be called manually after confirming the migration was successful.
	 * It will mark old quote conversations as migrated but not delete them.
	 */
	public static function cleanup_migrated_conversations() {
		// This is intentionally left as a manual process
		// Administrators can choose to delete old conversations after verifying migration
		
		$migrated_conversations = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_migrated_to_quote',
					'compare' => 'EXISTS',
				),
			),
		) );

		foreach ( $migrated_conversations as $conversation ) {
			// Change status to indicate migration
			wp_update_post( array(
				'ID'          => $conversation->ID,
				'post_status' => 'private',
				'post_title'  => '[MIGRATED] ' . $conversation->post_title,
			) );
		}

		return count( $migrated_conversations );
	}
}
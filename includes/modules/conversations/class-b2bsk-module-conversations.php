<?php
/**
 * Conversations Module
 *
 * Handles private messaging between customers and administrators,
 * including conversation management, messaging system, and My Account integration.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Conversations
 */

namespace B2BSalesKit\Modules\Conversations;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Conversations module class.
 */
class B2BSK_Module_Conversations implements B2BSK_Module_Interface {

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Customer Conversations', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // Conversations can work independently
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		$this->register_cpt();
		flush_rewrite_rules();
		$this->setup_default_settings();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		$this->cleanup_conversation_caches();
	}

	/**
	 * Initialize the conversations module.
	 */
	public function init() {
		$this->register_cpt();
		$this->init_hooks();
		$this->register_endpoints();
	}

	/**
	 * Register the conversations CPT.
	 */
	private function register_cpt() {
		$args = array(
			'label'               => __( 'Conversations', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Conversations', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Conversation', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Conversations', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Conversation', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Conversation', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Conversation', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Conversation', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Conversation', 'b2b-sales-kit' ),
				'all_items'             => __( 'All Conversations', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Conversations', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Conversations:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No conversations found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No conversations found in Trash.', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'b2b-sales-kit',
			'query_var'          => true,
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => null,
			'supports'           => array( 'title' ),
		);

		register_post_type( 'b2bsk_convo', $args );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Admin metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_convo', array( $this, 'save_conversation_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_convo_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_convo_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );
		add_filter( 'manage_edit-b2bsk_convo_sortable_columns', array( $this, 'make_columns_sortable' ) );

		// AJAX handlers
		add_action( 'wp_ajax_b2b_sales_kit_admin_send_reply', array( $this, 'handle_admin_reply' ) );
		add_action( 'wp_ajax_b2b_sales_kit_user_send_reply', array( $this, 'handle_user_reply' ) );
		add_action( 'wp_ajax_b2b_sales_kit_user_start_conversation', array( $this, 'handle_start_conversation' ) );

		// My Account integration
		add_action( 'init', array( $this, 'add_my_account_endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_my_account_menu_item' ) );
		add_action( 'woocommerce_account_conversations_endpoint', array( $this, 'render_conversations_page' ) );
		add_action( 'woocommerce_account_conversation_endpoint', array( $this, 'render_conversation_page' ) );

		// Admin menu badge
		add_action( 'admin_menu', array( $this, 'add_admin_menu_badge' ), 999 );

		// Enqueue scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
	}

	/**
	 * Register My Account endpoints.
	 */
	public function add_my_account_endpoints() {
		add_rewrite_endpoint( 'conversations', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'conversation', EP_ROOT | EP_PAGES );
	}

	/**
	 * Register endpoints for URL rewriting.
	 */
	private function register_endpoints() {
		// This is called in init() after add_my_account_endpoints
	}

	/**
	 * Add metaboxes for conversations.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-conversation-details',
			__( 'Conversation Details', 'b2b-sales-kit' ),
			array( $this, 'render_conversation_details_metabox' ),
			'b2bsk_convo',
			'side',
			'high'
		);

		add_meta_box(
			'b2bsk-conversation-messages',
			__( 'Messages', 'b2b-sales-kit' ),
			array( $this, 'render_messages_metabox' ),
			'b2bsk_convo',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-conversation-actions',
			__( 'Actions', 'b2b-sales-kit' ),
			array( $this, 'render_actions_metabox' ),
			'b2bsk_convo',
			'side',
			'default'
		);
	}

	/**
	 * Render conversation details metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_conversation_details_metabox( $post ) {
		$user_id = get_post_meta( $post->ID, '_b2bsk_conversation_user_id', true );
		$user_name = get_post_meta( $post->ID, '_b2bsk_conversation_user_name', true );
		$user_email = get_post_meta( $post->ID, '_b2bsk_conversation_user_email', true );
		$status = get_post_meta( $post->ID, '_b2bsk_conversation_status', true );
		$type = get_post_meta( $post->ID, '_b2bsk_conversation_type', true );
		$date_created = get_post_meta( $post->ID, '_b2bsk_conversation_date_created', true );
		$last_reply = get_post_meta( $post->ID, '_b2bsk_conversation_last_reply', true );

		?>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'User', 'b2b-sales-kit' ); ?></th>
				<td>
					<?php if ( $user_id ) : ?>
						<a href="<?php echo esc_url( get_edit_user_link( $user_id ) ); ?>" target="_blank">
							<?php echo esc_html( $user_name ?: get_userdata( $user_id )->display_name ); ?>
						</a><br>
						<small><?php echo esc_html( $user_email ?: get_userdata( $user_id )->user_email ); ?></small>
					<?php else : ?>
						<?php echo esc_html( $user_name ); ?><br>
						<small><?php echo esc_html( $user_email ); ?></small>
					<?php endif; ?>
				</td>
			</tr>
			
			<tr>
				<th><label for="conversation_status"><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></label></th>
				<td>
					<select name="conversation_status" id="conversation_status">
						<option value="new" <?php selected( 'new', $status ); ?>><?php esc_html_e( 'New', 'b2b-sales-kit' ); ?></option>
						<option value="open" <?php selected( 'open', $status ); ?>><?php esc_html_e( 'Open', 'b2b-sales-kit' ); ?></option>
						<option value="pending_customer" <?php selected( 'pending_customer', $status ); ?>><?php esc_html_e( 'Pending Customer', 'b2b-sales-kit' ); ?></option>
						<option value="resolved" <?php selected( 'resolved', $status ); ?>><?php esc_html_e( 'Resolved', 'b2b-sales-kit' ); ?></option>
						<option value="closed" <?php selected( 'closed', $status ); ?>><?php esc_html_e( 'Closed', 'b2b-sales-kit' ); ?></option>
					</select>
				</td>
			</tr>
			
			<tr>
				<th><?php esc_html_e( 'Type', 'b2b-sales-kit' ); ?></th>
				<td>
					<?php
					$type_labels = array(
						'message'       => __( 'Message', 'b2b-sales-kit' ),
						'quote_request' => __( 'Quote Request', 'b2b-sales-kit' ),
					);
					echo esc_html( $type_labels[ $type ] ?? $type );
					?>
				</td>
			</tr>
			
			<tr>
				<th><?php esc_html_e( 'Date Started', 'b2b-sales-kit' ); ?></th>
				<td><?php echo esc_html( $date_created ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date_created ) ) : '' ); ?></td>
			</tr>
			
			<tr>
				<th><?php esc_html_e( 'Last Reply', 'b2b-sales-kit' ); ?></th>
				<td><?php echo esc_html( $last_reply ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last_reply ) ) : __( 'No replies yet', 'b2b-sales-kit' ) ); ?></td>
			</tr>
		</table>

		<?php if ( 'quote_request' === $type ) : ?>
			<hr>
			<h4><?php esc_html_e( 'Quote Request Details', 'b2b-sales-kit' ); ?></h4>
			<?php $this->render_quote_request_details( $post->ID ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render quote request details.
	 *
	 * @param int $conversation_id Conversation ID.
	 */
	private function render_quote_request_details( $conversation_id ) {
		$cart_items = get_post_meta( $conversation_id, '_b2bsk_conversation_cart_items', true );
		$custom_fields = get_post_meta( $conversation_id, '_b2bsk_quote_custom_fields_data', true );

		if ( ! empty( $cart_items ) ) {
			echo '<h5>' . esc_html__( 'Requested Products', 'b2b-sales-kit' ) . '</h5>';
			echo '<ul>';
			foreach ( $cart_items as $item ) {
				echo '<li>';
				echo esc_html( $item['product_name'] ) . ' (Qty: ' . esc_html( $item['quantity'] ) . ')';
				if ( ! empty( $item['price'] ) ) {
					echo ' - ' . wc_price( $item['price'] );
				}
				echo '</li>';
			}
			echo '</ul>';
		}

		if ( ! empty( $custom_fields ) ) {
			echo '<h5>' . esc_html__( 'Custom Fields', 'b2b-sales-kit' ) . '</h5>';
			echo '<ul>';
			foreach ( $custom_fields as $field_id => $value ) {
				$field_title = get_the_title( $field_id );
				echo '<li><strong>' . esc_html( $field_title ) . ':</strong> ' . esc_html( $value ) . '</li>';
			}
			echo '</ul>';
		}
	}

	/**
	 * Render messages metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_messages_metabox( $post ) {
		wp_nonce_field( 'b2bsk_conversation_meta', 'b2bsk_conversation_meta_nonce' );
		
		$messages = get_post_meta( $post->ID, '_b2bsk_messages_log', true );
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}

		// Add initial message if exists
		if ( $post->post_content ) {
			$user_name = get_post_meta( $post->ID, '_b2bsk_conversation_user_name', true );
			$date_created = get_post_meta( $post->ID, '_b2bsk_conversation_date_created', true );
			
			array_unshift( $messages, array(
				'content'   => $post->post_content,
				'author_id' => get_post_meta( $post->ID, '_b2bsk_conversation_user_id', true ),
				'author_name' => $user_name,
				'timestamp' => $date_created,
				'is_admin'  => false,
			) );
		}

		echo '<div class="b2bsk-messages-container">';
		
		if ( empty( $messages ) ) {
			echo '<p><em>' . esc_html__( 'No messages yet.', 'b2b-sales-kit' ) . '</em></p>';
		} else {
			foreach ( $messages as $message ) {
				$this->render_message( $message );
			}
		}
		
		echo '</div>';

		// Reply form
		echo '<div class="b2bsk-reply-form">';
		echo '<h4>' . esc_html__( 'Send Reply', 'b2b-sales-kit' ) . '</h4>';
		echo '<textarea name="admin_reply_message" id="admin_reply_message" rows="4" style="width: 100%;" placeholder="' . esc_attr__( 'Type your reply here...', 'b2b-sales-kit' ) . '"></textarea>';
		echo '<p><button type="button" id="send_admin_reply" class="button button-primary" data-conversation-id="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Send Reply', 'b2b-sales-kit' ) . '</button></p>';
		echo '<div id="reply-response" style="display: none;"></div>';
		echo '</div>';
	}

	/**
	 * Render individual message.
	 *
	 * @param array $message Message data.
	 */
	private function render_message( $message ) {
		$is_admin = ! empty( $message['is_admin'] );
		$author_name = $message['author_name'] ?? ( $is_admin ? __( 'Administrator', 'b2b-sales-kit' ) : __( 'Customer', 'b2b-sales-kit' ) );
		$timestamp = $message['timestamp'] ?? '';
		$content = $message['content'] ?? '';

		echo '<div class="b2bsk-message ' . ( $is_admin ? 'admin-message' : 'user-message' ) . '">';
		echo '<div class="message-header">';
		echo '<strong>' . esc_html( $author_name ) . '</strong>';
		if ( $timestamp ) {
			echo ' <span class="message-time">(' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $timestamp ) ) ) . ')</span>';
		}
		echo '</div>';
		echo '<div class="message-content">' . wp_kses_post( wpautop( $content ) ) . '</div>';
		echo '</div>';
	}

	/**
	 * Render actions metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_actions_metabox( $post ) {
		$type = get_post_meta( $post->ID, '_b2bsk_conversation_type', true );
		
		if ( 'quote_request' === $type ) {
			$offer_link = admin_url( 'post-new.php?post_type=b2bsk_offer&conversation_id=' . $post->ID );
			echo '<p><a href="' . esc_url( $offer_link ) . '" class="button button-secondary">' . esc_html__( 'Make Offer', 'b2b-sales-kit' ) . '</a></p>';
		}
		
		echo '<p><em>' . esc_html__( 'Additional actions will be available here.', 'b2b-sales-kit' ) . '</em></p>';
	}

	/**
	 * Save conversation meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_conversation_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_conversation_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_conversation_meta_nonce'], 'b2bsk_conversation_meta' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Don't save on autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Save status
		if ( isset( $_POST['conversation_status'] ) ) {
			$status = sanitize_text_field( $_POST['conversation_status'] );
			update_post_meta( $post_id, '_b2bsk_conversation_status', $status );
		}
	}

	/**
	 * Add admin columns for conversations.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = $columns['title'];
		$new_columns['user'] = __( 'User', 'b2b-sales-kit' );
		$new_columns['type'] = __( 'Type', 'b2b-sales-kit' );
		$new_columns['status'] = __( 'Status', 'b2b-sales-kit' );
		$new_columns['last_reply'] = __( 'Last Reply', 'b2b-sales-kit' );
		$new_columns['date'] = $columns['date'];
		
		return $new_columns;
	}

	/**
	 * Display admin column content.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function display_admin_columns( $column, $post_id ) {
		switch ( $column ) {
			case 'user':
				$user_id = get_post_meta( $post_id, '_b2bsk_conversation_user_id', true );
				$user_name = get_post_meta( $post_id, '_b2bsk_conversation_user_name', true );
				$user_email = get_post_meta( $post_id, '_b2bsk_conversation_user_email', true );
				
				if ( $user_id ) {
					$user = get_userdata( $user_id );
					if ( $user ) {
						echo '<a href="' . esc_url( get_edit_user_link( $user_id ) ) . '" target="_blank">';
						echo esc_html( $user->display_name );
						echo '</a><br><small>' . esc_html( $user->user_email ) . '</small>';
					} else {
						echo esc_html( $user_name ?: __( 'Unknown', 'b2b-sales-kit' ) );
						if ( $user_email ) {
							echo '<br><small>' . esc_html( $user_email ) . '</small>';
						}
					}
				} else {
					echo esc_html( $user_name ?: __( 'Guest', 'b2b-sales-kit' ) );
					if ( $user_email ) {
						echo '<br><small>' . esc_html( $user_email ) . '</small>';
					}
				}
				break;
				
			case 'type':
				$type = get_post_meta( $post_id, '_b2bsk_conversation_type', true );
				$type_labels = array(
					'message'       => __( 'Message', 'b2b-sales-kit' ),
					'quote_request' => __( 'Quote Request', 'b2b-sales-kit' ),
				);
				echo esc_html( $type_labels[ $type ] ?? $type );
				break;
				
			case 'status':
				$status = get_post_meta( $post_id, '_b2bsk_conversation_status', true );
				$status_labels = array(
					'new'               => __( 'New', 'b2b-sales-kit' ),
					'open'              => __( 'Open', 'b2b-sales-kit' ),
					'pending_customer'  => __( 'Pending Customer', 'b2b-sales-kit' ),
					'resolved'          => __( 'Resolved', 'b2b-sales-kit' ),
					'closed'            => __( 'Closed', 'b2b-sales-kit' ),
				);
				$label = $status_labels[ $status ] ?? $status;
				$class = 'new' === $status ? 'status-new' : '';
				echo '<span class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
				break;
				
			case 'last_reply':
				$last_reply = get_post_meta( $post_id, '_b2bsk_conversation_last_reply', true );
				if ( $last_reply ) {
					echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $last_reply ) ) );
				} else {
					echo '<em>' . esc_html__( 'No replies', 'b2b-sales-kit' ) . '</em>';
				}
				break;
		}
	}

	/**
	 * Make admin columns sortable.
	 *
	 * @param array $sortable_columns Sortable columns.
	 * @return array Modified sortable columns.
	 */
	public function make_columns_sortable( $sortable_columns ) {
		$sortable_columns['type'] = '_b2bsk_conversation_type';
		$sortable_columns['status'] = '_b2bsk_conversation_status';
		$sortable_columns['last_reply'] = '_b2bsk_conversation_last_reply';
		
		return $sortable_columns;
	}

	/**
	 * Handle admin reply via AJAX.
	 */
	public function handle_admin_reply() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_admin_reply' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check permissions
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'b2b-sales-kit' ) );
		}

		$conversation_id = absint( $_POST['conversation_id'] ?? 0 );
		$message = sanitize_textarea_field( $_POST['message'] ?? '' );

		if ( ! $conversation_id || ! $message ) {
			wp_send_json_error( __( 'Missing required data.', 'b2b-sales-kit' ) );
		}

		// Get current messages
		$messages = get_post_meta( $conversation_id, '_b2bsk_messages_log', true );
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}

		// Add new message
		$current_user = wp_get_current_user();
		$new_message = array(
			'content'     => $message,
			'author_id'   => $current_user->ID,
			'author_name' => $current_user->display_name,
			'timestamp'   => current_time( 'mysql' ),
			'is_admin'    => true,
		);

		$messages[] = $new_message;

		// Update messages
		update_post_meta( $conversation_id, '_b2bsk_messages_log', $messages );

		// Update conversation status and last reply
		update_post_meta( $conversation_id, '_b2bsk_conversation_status', 'pending_customer' );
		update_post_meta( $conversation_id, '_b2bsk_conversation_last_reply', current_time( 'mysql' ) );

		// Send email notification to customer
		$this->send_reply_notification( $conversation_id, $message, false );

		wp_send_json_success( array(
			'message' => __( 'Reply sent successfully.', 'b2b-sales-kit' ),
			'html'    => $this->get_message_html( $new_message ),
		) );
	}

	/**
	 * Handle user reply via AJAX.
	 */
	public function handle_user_reply() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_user_reply' ) || ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$conversation_id = absint( $_POST['conversation_id'] ?? 0 );
		$message = sanitize_textarea_field( $_POST['message'] ?? '' );
		$user_id = get_current_user_id();

		if ( ! $conversation_id || ! $message || ! $user_id ) {
			wp_send_json_error( __( 'Missing required data.', 'b2b-sales-kit' ) );
		}

		// Verify user owns this conversation
		$conversation_user_id = intval( get_post_meta( $conversation_id, '_b2bsk_conversation_user_id', true ) );
		if ( ! $user_id || $conversation_user_id !== $user_id ) {
			wp_send_json_error( __( 'Permission denied.', 'b2b-sales-kit' ), 403 );
		}

		// Get current messages
		$messages = get_post_meta( $conversation_id, '_b2bsk_messages_log', true );
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}

		// Add new message
		$user = wp_get_current_user();
		$new_message = array(
			'content'     => $message,
			'author_id'   => $user->ID,
			'author_name' => $user->display_name,
			'timestamp'   => current_time( 'mysql' ),
			'is_admin'    => false,
		);

		$messages[] = $new_message;

		// Update messages
		update_post_meta( $conversation_id, '_b2bsk_messages_log', $messages );

		// Update conversation status and last reply
		update_post_meta( $conversation_id, '_b2bsk_conversation_status', 'open' );
		update_post_meta( $conversation_id, '_b2bsk_conversation_last_reply', current_time( 'mysql' ) );

		// Send email notification to admin
		$this->send_reply_notification( $conversation_id, $message, true );

		wp_send_json_success( array(
			'message' => __( 'Reply sent successfully.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Handle starting new conversation via AJAX.
	 */
	public function handle_start_conversation() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_start_conversation' ) || ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$title = sanitize_text_field( $_POST['title'] ?? '' );
		$message = sanitize_textarea_field( $_POST['message'] ?? '' );
		$user_id = get_current_user_id();

		if ( ! $title || ! $message || ! $user_id ) {
			wp_send_json_error( __( 'All fields are required.', 'b2b-sales-kit' ) );
		}

		$user = wp_get_current_user();

		// Create conversation
		$conversation_data = array(
			'post_title'   => $title,
			'post_content' => $message,
			'post_type'    => 'b2bsk_convo',
			'post_status'  => 'publish',
			'meta_input'   => array(
				'_b2bsk_conversation_type'         => 'message',
				'_b2bsk_conversation_status'       => 'new',
				'_b2bsk_conversation_user_id'      => $user_id,
				'_b2bsk_conversation_user_name'    => $user->display_name,
				'_b2bsk_conversation_user_email'   => $user->user_email,
				'_b2bsk_conversation_date_created' => current_time( 'mysql' ),
				'_b2bsk_conversation_last_reply'   => current_time( 'mysql' ),
			),
		);

		$conversation_id = wp_insert_post( $conversation_data );

		if ( is_wp_error( $conversation_id ) ) {
			wp_send_json_error( __( 'Failed to create conversation.', 'b2b-sales-kit' ) );
		}

		// Send email notification
		$this->send_new_conversation_notification( $conversation_id, $title, $message );

		wp_send_json_success( array(
			'message'         => __( 'Conversation started successfully.', 'b2b-sales-kit' ),
			'conversation_id' => $conversation_id,
		) );
	}

	/**
	 * Send reply notification email.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $message         Message content.
	 * @param bool   $to_admin        Whether to send to admin.
	 */
	private function send_reply_notification( $conversation_id, $message, $to_admin ) {
		$conversation = get_post( $conversation_id );
		if ( ! $conversation ) {
			return;
		}

		if ( $to_admin ) {
			// Send to admin
			$to = get_option( 'admin_email' );
			$subject = sprintf( __( 'New reply in conversation: %s', 'b2b-sales-kit' ), $conversation->post_title );
		} else {
			// Send to customer
			$user_email = get_post_meta( $conversation_id, '_b2bsk_conversation_user_email', true );
			$to = $user_email;
			$subject = sprintf( __( 'New reply from %s', 'b2b-sales-kit' ), get_bloginfo( 'name' ) );
		}

		$admin_link = admin_url( 'post.php?post=' . $conversation_id . '&action=edit' );
		$customer_link = wc_get_account_endpoint_url( 'conversation' ) . $conversation_id . '/';

		$email_message = sprintf(
			__( "New reply in conversation: %s\n\nMessage:\n%s\n\nView conversation: %s", 'b2b-sales-kit' ),
			$conversation->post_title,
			$message,
			$to_admin ? $admin_link : $customer_link
		);

		wp_mail( $to, $subject, $email_message );
	}

	/**
	 * Send new conversation notification.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $title           Conversation title.
	 * @param string $message         Initial message.
	 */
	private function send_new_conversation_notification( $conversation_id, $title, $message ) {
		$admin_email = get_option( 'admin_email' );
		$subject = sprintf( __( 'New conversation: %s', 'b2b-sales-kit' ), $title );
		
		$user = wp_get_current_user();
		$admin_link = admin_url( 'post.php?post=' . $conversation_id . '&action=edit' );

		$email_message = sprintf(
			__( "New conversation started by %s:\n\nTitle: %s\nMessage: %s\n\nView conversation: %s", 'b2b-sales-kit' ),
			$user->display_name,
			$title,
			$message,
			$admin_link
		);

		wp_mail( $admin_email, $subject, $email_message );
	}

	/**
	 * Get HTML for a message.
	 *
	 * @param array $message Message data.
	 * @return string HTML output.
	 */
	private function get_message_html( $message ) {
		ob_start();
		$this->render_message( $message );
		return ob_get_clean();
	}

	/**
	 * Add conversations to My Account menu.
	 *
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_my_account_menu_item( $items ) {
		$new_items = array();
		
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			
			if ( 'orders' === $key ) {
				$unread_count = $this->get_user_unread_count();
				$badge = $unread_count > 0 ? ' <span class="count">(' . $unread_count . ')</span>' : '';
				$new_items['conversations'] = __( 'Conversations', 'b2b-sales-kit' ) . $badge;
			}
		}
		
		return $new_items;
	}

	/**
	 * Get unread conversation count for current user.
	 *
	 * @return int Unread count.
	 */
	private function get_user_unread_count() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return 0;
		}

		$conversations = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => '_b2bsk_conversation_user_id',
					'value' => $user_id,
				),
				array(
					'key'     => '_b2bsk_conversation_status',
					'value'   => array( 'resolved', 'closed' ),
					'compare' => 'NOT IN',
				),
			),
		) );

		$unread_count = 0;
		foreach ( $conversations as $conversation_id ) {
			$messages = get_post_meta( $conversation_id, '_b2bsk_messages_log', true );
			if ( ! empty( $messages ) ) {
				$last_message = end( $messages );
				if ( ! empty( $last_message['is_admin'] ) ) {
					$unread_count++;
				}
			}
		}

		return $unread_count;
	}

	/**
	 * Render conversations page in My Account.
	 */
	public function render_conversations_page() {
		$user_id = get_current_user_id();
		
		$conversations = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'meta_query'     => array(
				array(
					'key'   => '_b2bsk_conversation_user_id',
					'value' => $user_id,
				),
			),
			'orderby'        => 'meta_value',
			'meta_key'       => '_b2bsk_conversation_last_reply',
			'order'          => 'DESC',
		) );

		?>
		<div class="b2bsk-conversations">
			<div class="conversations-header">
				<h3><?php esc_html_e( 'My Conversations', 'b2b-sales-kit' ); ?></h3>
				<button type="button" id="start-new-conversation" class="button"><?php esc_html_e( 'Start New Conversation', 'b2b-sales-kit' ); ?></button>
			</div>

			<?php if ( empty( $conversations ) ) : ?>
				<p><?php esc_html_e( 'You have no conversations yet.', 'b2b-sales-kit' ); ?></p>
			<?php else : ?>
				<table class="shop_table conversations_table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Subject', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Type', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Last Reply', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $conversations as $conversation ) : ?>
							<?php
							$type = get_post_meta( $conversation->ID, '_b2bsk_conversation_type', true );
							$status = get_post_meta( $conversation->ID, '_b2bsk_conversation_status', true );
							$last_reply = get_post_meta( $conversation->ID, '_b2bsk_conversation_last_reply', true );
							?>
							<tr>
								<td><?php echo esc_html( $conversation->post_title ); ?></td>
								<td>
									<?php
									$type_labels = array(
										'message'       => __( 'Message', 'b2b-sales-kit' ),
										'quote_request' => __( 'Quote Request', 'b2b-sales-kit' ),
									);
									echo esc_html( $type_labels[ $type ] ?? $type );
									?>
								</td>
								<td>
									<?php
									$status_labels = array(
										'new'               => __( 'New', 'b2b-sales-kit' ),
										'open'              => __( 'Open', 'b2b-sales-kit' ),
										'pending_customer'  => __( 'Pending Reply', 'b2b-sales-kit' ),
										'resolved'          => __( 'Resolved', 'b2b-sales-kit' ),
										'closed'            => __( 'Closed', 'b2b-sales-kit' ),
									);
									echo esc_html( $status_labels[ $status ] ?? $status );
									?>
								</td>
								<td>
									<?php
									if ( $last_reply ) {
										echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $last_reply ) ) );
									} else {
										echo esc_html__( 'No replies', 'b2b-sales-kit' );
									}
									?>
								</td>
								<td>
									<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'conversation' ) . $conversation->ID . '/' ); ?>" class="button"><?php esc_html_e( 'View', 'b2b-sales-kit' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<!-- New Conversation Modal -->
			<div id="new-conversation-modal" style="display: none;">
				<div class="modal-content">
					<h4><?php esc_html_e( 'Start New Conversation', 'b2b-sales-kit' ); ?></h4>
					<form id="new-conversation-form">
						<?php wp_nonce_field( 'b2bsk_start_conversation', 'nonce' ); ?>
						<p>
							<label for="conversation_title"><?php esc_html_e( 'Subject', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
							<input type="text" name="title" id="conversation_title" required />
						</p>
						<p>
							<label for="conversation_message"><?php esc_html_e( 'Message', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
							<textarea name="message" id="conversation_message" rows="4" required></textarea>
						</p>
						<p>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Start Conversation', 'b2b-sales-kit' ); ?></button>
							<button type="button" id="cancel-conversation" class="button"><?php esc_html_e( 'Cancel', 'b2b-sales-kit' ); ?></button>
						</p>
						<div id="conversation-response" style="display: none;"></div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render individual conversation page in My Account.
	 */
	public function render_conversation_page() {
		$conversation_id = get_query_var( 'conversation' );
		$user_id = get_current_user_id();
		
		if ( ! $conversation_id ) {
			echo '<p>' . esc_html__( 'Conversation not found.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		$conversation = get_post( $conversation_id );
		if ( ! $conversation || 'b2bsk_convo' !== $conversation->post_type ) {
			echo '<p>' . esc_html__( 'Conversation not found.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		// Check if user owns this conversation
		$conversation_user_id = get_post_meta( $conversation_id, '_b2bsk_conversation_user_id', true );
		if ( $conversation_user_id != $user_id ) {
			echo '<p>' . esc_html__( 'You do not have permission to view this conversation.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		$messages = get_post_meta( $conversation_id, '_b2bsk_messages_log', true );
		if ( ! is_array( $messages ) ) {
			$messages = array();
		}
		
		// Add initial message
		if ( $conversation->post_content ) {
			$user_name = get_post_meta( $conversation_id, '_b2bsk_conversation_user_name', true );
			$date_created = get_post_meta( $conversation_id, '_b2bsk_conversation_date_created', true );
			
			array_unshift( $messages, array(
				'content'     => $conversation->post_content,
				'author_id'   => $user_id,
				'author_name' => $user_name,
				'timestamp'   => $date_created,
				'is_admin'    => false,
			) );
		}
		
		?>
		<div class="b2bsk-conversation-view">
			<h3><?php echo esc_html( $conversation->post_title ); ?></h3>
			
			<div class="conversation-messages">
				<?php if ( empty( $messages ) ) : ?>
					<p><em><?php esc_html_e( 'No messages in this conversation.', 'b2b-sales-kit' ); ?></em></p>
				<?php else : ?>
					<?php foreach ( $messages as $message ) : ?>
						<?php $this->render_frontend_message( $message ); ?>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			
			<div class="reply-form">
				<h4><?php esc_html_e( 'Send Reply', 'b2b-sales-kit' ); ?></h4>
				<form id="user-reply-form">
					<?php wp_nonce_field( 'b2bsk_user_reply', 'nonce' ); ?>
					<input type="hidden" name="conversation_id" value="<?php echo esc_attr( $conversation_id ); ?>" />
					<textarea name="message" rows="4" placeholder="<?php esc_attr_e( 'Type your reply here...', 'b2b-sales-kit' ); ?>" required></textarea>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send Reply', 'b2b-sales-kit' ); ?></button></p>
					<div id="reply-response" style="display: none;"></div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render frontend message.
	 *
	 * @param array $message Message data.
	 */
	private function render_frontend_message( $message ) {
		$is_admin = ! empty( $message['is_admin'] );
		$author_name = $message['author_name'] ?? ( $is_admin ? __( 'Support Team', 'b2b-sales-kit' ) : __( 'You', 'b2b-sales-kit' ) );
		$timestamp = $message['timestamp'] ?? '';
		$content = $message['content'] ?? '';

		echo '<div class="conversation-message ' . ( $is_admin ? 'admin-message' : 'user-message' ) . '">';
		echo '<div class="message-header">';
		echo '<strong>' . esc_html( $author_name ) . '</strong>';
		if ( $timestamp ) {
			echo ' <span class="message-time">(' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $timestamp ) ) ) . ')</span>';
		}
		echo '</div>';
		echo '<div class="message-content">' . wp_kses_post( wpautop( $content ) ) . '</div>';
		echo '</div>';
	}

	/**
	 * Add admin menu badge for unread conversations.
	 */
	public function add_admin_menu_badge() {
		global $menu;
		
		$unread_count = $this->get_admin_unread_count();
		if ( $unread_count > 0 ) {
			foreach ( $menu as $key => $menu_item ) {
				if ( 'b2b-sales-kit' === $menu_item[2] ) {
					$menu[ $key ][0] .= ' <span class="awaiting-mod count-' . $unread_count . '"><span class="pending-count">' . $unread_count . '</span></span>';
					break;
				}
			}
		}
	}

	/**
	 * Get admin unread conversation count.
	 *
	 * @return int Unread count.
	 */
	private function get_admin_unread_count() {
		$conversations = get_posts( array(
			'post_type'      => 'b2bsk_convo',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_conversation_status',
					'value'   => array( 'resolved', 'closed' ),
					'compare' => 'NOT IN',
				),
			),
		) );

		$unread_count = 0;
		foreach ( $conversations as $conversation_id ) {
			$messages = get_post_meta( $conversation_id, '_b2bsk_messages_log', true );
			if ( ! empty( $messages ) ) {
				$last_message = end( $messages );
				if ( empty( $last_message['is_admin'] ) ) {
					$unread_count++;
				}
			}
		}

		return $unread_count;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		
		$screen = get_current_screen();
		if ( ! $screen || 'b2bsk_convo' !== $screen->post_type ) {
			return;
		}
		
		wp_enqueue_script(
			'b2bsk-conversations-admin',
			plugin_dir_url( __FILE__ ) . '../assets/conversations-admin.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);
		
		wp_localize_script( 'b2bsk-conversations-admin', 'b2bsk_conversations_admin', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'b2bsk_admin_reply' ),
		) );
		
		wp_enqueue_style(
			'b2bsk-conversations-admin',
			plugin_dir_url( __FILE__ ) . '../assets/conversations-admin.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Enqueue frontend scripts.
	 */
	public function enqueue_frontend_scripts() {
		if ( is_account_page() ) {
			wp_enqueue_script(
				'b2bsk-conversations',
				plugin_dir_url( __FILE__ ) . '../assets/conversations.js',
				array( 'jquery' ),
				'1.0.0',
				true
			);
			
			wp_localize_script( 'b2bsk-conversations', 'b2bsk_conversations', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'user_nonce' => wp_create_nonce( 'b2bsk_user_reply' ),
				'start_nonce' => wp_create_nonce( 'b2bsk_start_conversation' ),
			) );
			
			wp_enqueue_style(
				'b2bsk-conversations',
				plugin_dir_url( __FILE__ ) . '../assets/conversations.css',
				array(),
				'1.0.0'
			);
		}
	}

	/**
	 * Setup default conversation settings.
	 */
	private function setup_default_settings() {
		$default_settings = array(
			'conversations_enabled' => 'yes',
			'conversation_notifications' => 'yes',
			'conversation_auto_close' => 'no',
		);

		$existing_settings = get_option( 'b2b_sales_kit_conversation_settings', array() );
		$settings = wp_parse_args( $existing_settings, $default_settings );
		update_option( 'b2b_sales_kit_conversation_settings', $settings );
	}

	/**
	 * Clean up conversation-related caches.
	 */
	private function cleanup_conversation_caches() {
		// Clear any conversation-related transients
		global $wpdb;
		$pattern = 'b2bsk_conversation_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
		
		// Clear user conversation caches
		$pattern = 'b2bsk_user_conversations_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
	}
}

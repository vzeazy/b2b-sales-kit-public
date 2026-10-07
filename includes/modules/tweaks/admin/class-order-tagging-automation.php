<?php
/**
 * Order Tagging Automation Rules Tweak
 *
 * Automatically applies tags to orders based on configurable rules for
 * improved order management, fulfillment workflows, and reporting.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;
use B2BSalesKit\Core\B2BSK_Helper;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order Tagging Automation Rules Class
 *
 * Provides automated order tagging based on configurable rules:
 * - SKU-based tagging for special handling requirements
 * - Customer group-based categorization
 * - Order value thresholds for priority handling
 * - Payment method specific tags
 * - Shipping method based categorization
 * - Custom rule evaluation engine
 *
 * @since 1.0.0
 */
class Order_Tagging_Automation extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'order_tagging_automation';
		$this->name        = __( 'Order Tagging Automation', 'b2b-sales-kit' );
		$this->description = __( 'Automatically apply tags to orders based on configurable rules for improved workflow management.', 'b2b-sales-kit' );
		$this->category    = 'admin';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * Requires WooCommerce and proper admin permissions.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return $this->is_woocommerce_available( '3.0.0' ) && current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * Sets up order processing hooks and admin interface.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Apply tags on new orders
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'apply_automated_tags' ), 20, 1 );
		add_action( 'woocommerce_new_order', array( $this, 'apply_automated_tags' ), 20, 1 );

		// Also apply on status changes
		add_action( 'woocommerce_order_status_changed', array( $this, 'apply_automated_tags_on_status_change' ), 20, 1 );

		// Admin interface
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

			// Display tags in admin order list
			add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_tags_column' ) );
			add_action( 'manage_shop_order_posts_custom_column', array( $this, 'display_tags_column' ), 10, 2 );

			// Add tags metabox to order edit screen
			add_action( 'add_meta_boxes', array( $this, 'add_tags_metabox' ) );

			// AJAX handlers
			add_action( 'wp_ajax_b2bsk_test_tagging_rules', array( $this, 'test_tagging_rules' ) );
			add_action( 'wp_ajax_b2bsk_bulk_apply_tags', array( $this, 'bulk_apply_tags' ) );
		}

		$this->log( 'Order Tagging Automation tweak initialized' );
	}

	/**
	 * Add settings page for tagging rules.
	 *
	 * Creates admin page for configuring tagging rules.
	 *
	 * @since 1.0.0
	 */
	public function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=shop_order',
			__( 'Order Tagging Rules', 'b2b-sales-kit' ),
			__( 'Tagging Rules', 'b2b-sales-kit' ),
			'manage_woocommerce',
			'b2bsk-order-tagging',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * Loads JavaScript and CSS for the tagging rules interface.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		// Load on our settings page and order edit pages
		if ( 'shop_order_page_b2bsk-order-tagging' === $hook || 
			 in_array( $hook, array( 'post.php', 'woocommerce_page_wc-orders' ), true ) ) {

			wp_enqueue_script(
				'b2bsk-order-tagging',
				B2B_SALES_KIT_URL . 'assets/js/order-tagging.js',
				array( 'jquery', 'wp-util' ),
				B2B_SALES_KIT_VERSION,
				true
			);

			wp_enqueue_style(
				'b2bsk-order-tagging',
				B2B_SALES_KIT_URL . 'assets/css/order-tagging.css',
				array(),
				B2B_SALES_KIT_VERSION
			);

			wp_localize_script( 'b2bsk-order-tagging', 'b2bsk_order_tagging', array(
				'ajax_url'    => admin_url( 'admin-ajax.php' ),
				'test_nonce'  => $this->create_nonce( 'b2bsk_test_tagging' ),
				'bulk_nonce'  => $this->create_nonce( 'b2bsk_bulk_tagging' ),
				'i18n'        => array(
					'testing_rules'     => __( 'Testing rules...', 'b2b-sales-kit' ),
					'test_complete'     => __( 'Test complete', 'b2b-sales-kit' ),
					'test_error'        => __( 'Test failed', 'b2b-sales-kit' ),
					'applying_bulk'     => __( 'Applying tags to orders...', 'b2b-sales-kit' ),
					'bulk_complete'     => __( 'Bulk tagging complete', 'b2b-sales-kit' ),
					'bulk_error'        => __( 'Bulk tagging failed', 'b2b-sales-kit' ),
					'confirm_bulk'      => __( 'Apply tagging rules to all existing orders? This may take a while.', 'b2b-sales-kit' ),
					'invalid_json'      => __( 'Invalid JSON format in rules', 'b2b-sales-kit' ),
				),
			) );
		}
	}

	/**
	 * Render the settings page.
	 *
	 * Displays the tagging rules configuration interface.
	 *
	 * @since 1.0.0
	 */
	public function render_settings_page() {
		$current_rules = $this->get_tagging_rules();
		$rule_stats = $this->get_rule_statistics();

		?>
		<div class="wrap b2bsk-order-tagging-settings">
			<h1><?php _e( 'Order Tagging Rules', 'b2b-sales-kit' ); ?></h1>
			<p><?php _e( 'Configure automated tagging rules to categorize orders for improved workflow management.', 'b2b-sales-kit' ); ?></p>

			<div class="b2bsk-tagging-stats">
				<h3><?php _e( 'Tagging Statistics', 'b2b-sales-kit' ); ?></h3>
				<div class="stats-grid">
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rule_stats['total_rules'] ); ?></span>
						<span class="stat-label"><?php _e( 'Active Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rule_stats['tagged_orders'] ); ?></span>
						<span class="stat-label"><?php _e( 'Tagged Orders', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( count( $rule_stats['unique_tags'] ) ); ?></span>
						<span class="stat-label"><?php _e( 'Unique Tags', 'b2b-sales-kit' ); ?></span>
					</div>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'b2bsk_order_tagging' ); ?>
				
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="b2bsk_tagging_rules"><?php _e( 'Tagging Rules (JSON)', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<textarea 
								id="b2bsk_tagging_rules" 
								name="b2bsk_tagging_rules" 
								rows="20" 
								cols="80" 
								class="large-text code"
							><?php echo esc_textarea( $this->get_rules_json() ); ?></textarea>
							<p class="description">
								<?php _e( 'JSON array of tagging rules. See documentation below for format examples.', 'b2b-sales-kit' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="b2bsk_enable_auto_tagging"><?php _e( 'Auto-apply on New Orders', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<input 
								type="checkbox" 
								id="b2bsk_enable_auto_tagging" 
								name="b2bsk_enable_auto_tagging" 
								value="yes" 
								<?php checked( $this->get_setting( 'enable_auto_tagging', 'yes' ), 'yes' ); ?>
							/>
							<label for="b2bsk_enable_auto_tagging"><?php _e( 'Automatically apply tags to new orders', 'b2b-sales-kit' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="b2bsk_tag_on_status_change"><?php _e( 'Tag on Status Change', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<input 
								type="checkbox" 
								id="b2bsk_tag_on_status_change" 
								name="b2bsk_tag_on_status_change" 
								value="yes" 
								<?php checked( $this->get_setting( 'tag_on_status_change', 'no' ), 'yes' ); ?>
							/>
							<label for="b2bsk_tag_on_status_change"><?php _e( 'Re-evaluate rules when order status changes', 'b2b-sales-kit' ); ?></label>
						</td>
					</tr>
				</table>

				<div class="b2bsk-tagging-actions">
					<?php submit_button( __( 'Save Rules', 'b2b-sales-kit' ), 'primary' ); ?>
					<button type="button" id="b2bsk-test-rules" class="button button-secondary">
						<?php _e( 'Test Rules', 'b2b-sales-kit' ); ?>
					</button>
					<button type="button" id="b2bsk-bulk-apply" class="button button-secondary">
						<?php _e( 'Apply to Existing Orders', 'b2b-sales-kit' ); ?>
					</button>
				</div>

				<div id="b2bsk-test-results" style="display: none;">
					<h3><?php _e( 'Test Results', 'b2b-sales-kit' ); ?></h3>
					<div id="b2bsk-test-content"></div>
				</div>
			</form>

			<div class="b2bsk-rule-documentation">
				<h3><?php _e( 'Rule Format Documentation', 'b2b-sales-kit' ); ?></h3>
				<div class="rule-examples">
					<?php $this->render_rule_examples(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render rule format examples.
	 *
	 * Displays documentation and examples for rule configuration.
	 *
	 * @since 1.0.0
	 */
	private function render_rule_examples() {
		$examples = array(
			array(
				'title'       => __( 'SKU Contains', 'b2b-sales-kit' ),
				'description' => __( 'Tag orders containing products with specific SKU patterns', 'b2b-sales-kit' ),
				'example'     => array(
					'condition' => 'contains_sku',
					'value'     => 'ASSEMBLY',
					'tag'       => 'Requires Assembly',
					'priority'  => 1,
				),
			),
			array(
				'title'       => __( 'Customer Group', 'b2b-sales-kit' ),
				'description' => __( 'Tag orders from specific customer groups', 'b2b-sales-kit' ),
				'example'     => array(
					'condition' => 'customer_group',
					'value'     => '123',
					'tag'       => 'VIP Customer',
					'priority'  => 2,
				),
			),
			array(
				'title'       => __( 'Order Value', 'b2b-sales-kit' ),
				'description' => __( 'Tag orders based on total value thresholds', 'b2b-sales-kit' ),
				'example'     => array(
					'condition' => 'order_total_over',
					'value'     => '1000',
					'tag'       => 'High Value',
					'priority'  => 3,
				),
			),
			array(
				'title'       => __( 'Payment Method', 'b2b-sales-kit' ),
				'description' => __( 'Tag orders by payment method used', 'b2b-sales-kit' ),
				'example'     => array(
					'condition' => 'payment_method',
					'value'     => 'b2bsk_invoice',
					'tag'       => 'Invoice Payment',
					'priority'  => 1,
				),
			),
			array(
				'title'       => __( 'Shipping Method', 'b2b-sales-kit' ),
				'description' => __( 'Tag orders by shipping method selected', 'b2b-sales-kit' ),
				'example'     => array(
					'condition' => 'shipping_method',
					'value'     => 'flat_rate',
					'tag'       => 'Standard Shipping',
					'priority'  => 1,
				),
			),
		);

		?>
		<div class="rule-examples-grid">
			<?php foreach ( $examples as $example ) : ?>
			<div class="rule-example">
				<h4><?php echo esc_html( $example['title'] ); ?></h4>
				<p><?php echo esc_html( $example['description'] ); ?></p>
				<pre><code><?php echo esc_html( json_encode( $example['example'], JSON_PRETTY_PRINT ) ); ?></code></pre>
			</div>
			<?php endforeach; ?>
		</div>

		<div class="rule-format-notes">
			<h4><?php _e( 'Available Conditions:', 'b2b-sales-kit' ); ?></h4>
			<ul>
				<li><code>contains_sku</code> - <?php _e( 'Check if any product SKU contains the specified string', 'b2b-sales-kit' ); ?></li>
				<li><code>customer_group</code> - <?php _e( 'Check customer\'s B2B group ID', 'b2b-sales-kit' ); ?></li>
				<li><code>order_total_over</code> - <?php _e( 'Check if order total exceeds the specified amount', 'b2b-sales-kit' ); ?></li>
				<li><code>order_total_under</code> - <?php _e( 'Check if order total is below the specified amount', 'b2b-sales-kit' ); ?></li>
				<li><code>payment_method</code> - <?php _e( 'Match specific payment method ID', 'b2b-sales-kit' ); ?></li>
				<li><code>shipping_method</code> - <?php _e( 'Match specific shipping method ID', 'b2b-sales-kit' ); ?></li>
				<li><code>item_count_over</code> - <?php _e( 'Check if order has more than specified number of items', 'b2b-sales-kit' ); ?></li>
				<li><code>customer_role</code> - <?php _e( 'Match customer\'s WordPress user role', 'b2b-sales-kit' ); ?></li>
			</ul>
			
			<h4><?php _e( 'Rule Properties:', 'b2b-sales-kit' ); ?></h4>
			<ul>
				<li><code>condition</code> - <?php _e( 'The condition type to evaluate (required)', 'b2b-sales-kit' ); ?></li>
				<li><code>value</code> - <?php _e( 'The value to compare against (required)', 'b2b-sales-kit' ); ?></li>
				<li><code>tag</code> - <?php _e( 'The tag to apply when condition matches (required)', 'b2b-sales-kit' ); ?></li>
				<li><code>priority</code> - <?php _e( 'Rule evaluation priority (optional, default: 10)', 'b2b-sales-kit' ); ?></li>
				<li><code>enabled</code> - <?php _e( 'Whether rule is active (optional, default: true)', 'b2b-sales-kit' ); ?></li>
			</ul>
		</div>
		<?php
	}

	/**
	 * Apply automated tags to an order.
	 *
	 * Evaluates all active rules against the order and applies matching tags.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID to process.
	 */
	public function apply_automated_tags( $order_id ) {
		if ( $this->get_setting( 'enable_auto_tagging', 'yes' ) !== 'yes' ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$rules = $this->get_tagging_rules();
		if ( empty( $rules ) ) {
			return;
		}

		$applied_tags = array();
		$existing_tags = $order->get_meta( '_b2bsk_automated_tags', true );
		if ( ! is_array( $existing_tags ) ) {
			$existing_tags = array();
		}

		// Sort rules by priority
		usort( $rules, function( $a, $b ) {
			$priority_a = isset( $a['priority'] ) ? intval( $a['priority'] ) : 10;
			$priority_b = isset( $b['priority'] ) ? intval( $b['priority'] ) : 10;
			return $priority_a - $priority_b;
		} );

		foreach ( $rules as $rule ) {
			// Skip disabled rules
			if ( isset( $rule['enabled'] ) && ! $rule['enabled'] ) {
				continue;
			}

			if ( $this->evaluate_rule( $rule, $order ) ) {
				$tag = sanitize_text_field( $rule['tag'] );
				if ( ! in_array( $tag, $applied_tags ) && ! in_array( $tag, $existing_tags ) ) {
					$applied_tags[] = $tag;
				}
			}
		}

		if ( ! empty( $applied_tags ) ) {
			// Merge with existing tags
			$all_tags = array_unique( array_merge( $existing_tags, $applied_tags ) );
			$order->update_meta_data( '_b2bsk_automated_tags', $all_tags );
			$order->save();

			// Add order note
			$order->add_order_note(
				sprintf( 
					__( 'Auto-applied tags: %s', 'b2b-sales-kit' ), 
					implode( ', ', $applied_tags ) 
				)
			);

			$this->log( sprintf( 'Applied tags to order #%d: %s', $order_id, implode( ', ', $applied_tags ) ) );
		}
	}

	/**
	 * Apply tags on order status change.
	 *
	 * Re-evaluates rules when order status changes if enabled.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 */
	public function apply_automated_tags_on_status_change( $order_id ) {
		if ( $this->get_setting( 'tag_on_status_change', 'no' ) === 'yes' ) {
			$this->apply_automated_tags( $order_id );
		}
	}

	/**
	 * Evaluate a single rule against an order.
	 *
	 * Checks if the order meets the rule conditions.
	 *
	 * @since 1.0.0
	 * @param array    $rule  The rule to evaluate.
	 * @param WC_Order $order The order to check.
	 * @return bool Whether the rule matches.
	 */
	private function evaluate_rule( $rule, $order ) {
		if ( ! isset( $rule['condition'] ) || ! isset( $rule['value'] ) ) {
			return false;
		}

		$condition = $rule['condition'];
		$value = $rule['value'];

		switch ( $condition ) {
			case 'contains_sku':
				foreach ( $order->get_items() as $item ) {
					$product = $item->get_product();
					if ( $product && $product->get_sku() && 
						 stripos( $product->get_sku(), $value ) !== false ) {
						return true;
					}
				}
				break;

			case 'customer_group':
				$customer_id = $order->get_user_id();
				if ( $customer_id && class_exists( 'B2BSalesKit\Core\B2BSK_Helper' ) ) {
					$group_id = B2BSK_Helper::get_user_group( $customer_id );
					return $group_id == $value;
				}
				break;

			case 'order_total_over':
				return $order->get_total() > floatval( $value );

			case 'order_total_under':
				return $order->get_total() < floatval( $value );

			case 'payment_method':
				return $order->get_payment_method() === $value;

			case 'shipping_method':
				$shipping_methods = $order->get_shipping_methods();
				foreach ( $shipping_methods as $method ) {
					if ( $method->get_method_id() === $value ) {
						return true;
					}
				}
				break;

			case 'item_count_over':
				return $order->get_item_count() > intval( $value );

			case 'customer_role':
				$customer_id = $order->get_user_id();
				if ( $customer_id ) {
					$customer = get_user_by( 'ID', $customer_id );
					if ( $customer && in_array( $value, $customer->roles ) ) {
						return true;
					}
				}
				break;
		}

		return false;
	}

	/**
	 * Add tags column to order list table.
	 *
	 * Adds a column to display order tags in the admin order list.
	 *
	 * @since 1.0.0
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_tags_column( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $column ) {
			$new_columns[ $key ] = $column;
			if ( 'order_status' === $key ) {
				$new_columns['b2bsk_tags'] = __( 'Tags', 'b2b-sales-kit' );
			}
		}
		return $new_columns;
	}

	/**
	 * Display tags in the order list column.
	 *
	 * Shows the tags for each order in the admin list.
	 *
	 * @since 1.0.0
	 * @param string $column  The column name.
	 * @param int    $post_id The order ID.
	 */
	public function display_tags_column( $column, $post_id ) {
		if ( 'b2bsk_tags' === $column ) {
			$order = wc_get_order( $post_id );
			if ( $order ) {
				$tags = $order->get_meta( '_b2bsk_automated_tags', true );
				if ( is_array( $tags ) && ! empty( $tags ) ) {
					echo '<div class="b2bsk-order-tags">';
					foreach ( $tags as $tag ) {
						echo '<span class="b2bsk-tag">' . esc_html( $tag ) . '</span>';
					}
					echo '</div>';
				} else {
					echo '<span class="b2bsk-no-tags">' . __( 'No tags', 'b2b-sales-kit' ) . '</span>';
				}
			}
		}
	}

	/**
	 * Add tags metabox to order edit screen.
	 *
	 * Displays order tags in a metabox on the order edit page.
	 *
	 * @since 1.0.0
	 */
	public function add_tags_metabox() {
		$screen = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_enabled()
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'b2bsk-order-tags',
			__( 'Automated Tags', 'b2b-sales-kit' ),
			array( $this, 'render_tags_metabox' ),
			$screen,
			'side',
			'default'
		);
	}

	/**
	 * Render the tags metabox content.
	 *
	 * Displays the tags metabox on the order edit screen.
	 *
	 * @since 1.0.0
	 * @param WP_Post|WC_Order $post_or_order The post or order object.
	 */
	public function render_tags_metabox( $post_or_order ) {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		$tags = $order->get_meta( '_b2bsk_automated_tags', true );
		if ( ! is_array( $tags ) ) {
			$tags = array();
		}

		?>
		<div class="b2bsk-tags-metabox">
			<?php if ( ! empty( $tags ) ) : ?>
				<div class="b2bsk-existing-tags">
					<?php foreach ( $tags as $tag ) : ?>
						<span class="b2bsk-tag"><?php echo esc_html( $tag ); ?></span>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p><?php _e( 'No automated tags applied to this order.', 'b2b-sales-kit' ); ?></p>
			<?php endif; ?>

			<div class="b2bsk-tag-actions">
				<button type="button" class="button button-secondary b2bsk-reapply-tags" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
					<?php _e( 'Re-apply Rules', 'b2b-sales-kit' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Test tagging rules via AJAX.
	 *
	 * Tests the current rules against a sample of orders.
	 *
	 * @since 1.0.0
	 */
	public function test_tagging_rules() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_test_tagging' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$rules_json = sanitize_textarea_field( $_POST['rules'] ?? '' );
		$rules = json_decode( $rules_json, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			wp_send_json_error( __( 'Invalid JSON format.', 'b2b-sales-kit' ) );
		}

		if ( ! is_array( $rules ) ) {
			wp_send_json_error( __( 'Rules must be an array.', 'b2b-sales-kit' ) );
		}

		// Get sample orders for testing
		$sample_orders = get_posts( array(
			'post_type'      => 'shop_order',
			'posts_per_page' => 10,
			'post_status'    => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
		) );

		$test_results = array();
		foreach ( $sample_orders as $post ) {
			$order = wc_get_order( $post->ID );
			if ( ! $order ) {
				continue;
			}

			$matched_rules = array();
			foreach ( $rules as $rule ) {
				if ( isset( $rule['enabled'] ) && ! $rule['enabled'] ) {
					continue;
				}

				if ( $this->evaluate_rule( $rule, $order ) ) {
					$matched_rules[] = $rule['tag'];
				}
			}

			$test_results[] = array(
				'order_id'     => $order->get_id(),
				'order_number' => $order->get_order_number(),
				'total'        => $order->get_formatted_order_total(),
				'matched_tags' => $matched_rules,
			);
		}

		wp_send_json_success( array(
			'test_results' => $test_results,
			'total_tested' => count( $sample_orders ),
		) );
	}

	/**
	 * Bulk apply tags to existing orders via AJAX.
	 *
	 * Applies current tagging rules to all existing orders.
	 *
	 * @since 1.0.0
	 */
	public function bulk_apply_tags() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_bulk_tagging' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		// Get all orders (limit to prevent timeout)
		$orders = get_posts( array(
			'post_type'      => 'shop_order',
			'posts_per_page' => 500, // Process in batches
			'post_status'    => array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-pending' ),
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_bulk_tagged',
					'compare' => 'NOT EXISTS',
				),
			),
		) );

		$processed = 0;
		$tagged = 0;

		foreach ( $orders as $post ) {
			$order = wc_get_order( $post->ID );
			if ( ! $order ) {
				continue;
			}

			// Clear existing automated tags for fresh application
			$order->delete_meta_data( '_b2bsk_automated_tags' );
			$order->save();

			// Apply tags
			$this->apply_automated_tags( $order->get_id() );

			// Mark as processed
			$order->update_meta_data( '_b2bsk_bulk_tagged', current_time( 'mysql' ) );
			$order->save();

			$processed++;

			// Check if tags were applied
			$tags = $order->get_meta( '_b2bsk_automated_tags', true );
			if ( is_array( $tags ) && ! empty( $tags ) ) {
				$tagged++;
			}
		}

		wp_send_json_success( array(
			'processed' => $processed,
			'tagged'    => $tagged,
			'message'   => sprintf( 
				__( 'Processed %d orders, %d received tags.', 'b2b-sales-kit' ), 
				$processed, 
				$tagged 
			),
		) );
	}

	/**
	 * Get tagging rules from settings.
	 *
	 * Retrieves and parses the tagging rules configuration.
	 *
	 * @since 1.0.0
	 * @return array Array of tagging rules.
	 */
	public function get_tagging_rules() {
		$rules_json = get_option( 'b2bsk_tagging_rules', '' );
		if ( empty( $rules_json ) ) {
			return $this->get_default_rules();
		}

		$rules = json_decode( $rules_json, true );
		return is_array( $rules ) ? $rules : $this->get_default_rules();
	}

	/**
	 * Get default tagging rules.
	 *
	 * Returns a set of example/default tagging rules.
	 *
	 * @since 1.0.0
	 * @return array Default rules array.
	 */
	private function get_default_rules() {
		return array(
			array(
				'condition' => 'contains_sku',
				'value'     => 'ASSEMBLY',
				'tag'       => 'Requires Assembly',
				'priority'  => 1,
				'enabled'   => true,
			),
			array(
				'condition' => 'order_total_over',
				'value'     => '1000',
				'tag'       => 'High Value',
				'priority'  => 2,
				'enabled'   => true,
			),
			array(
				'condition' => 'payment_method',
				'value'     => 'b2bsk_invoice',
				'tag'       => 'Invoice Payment',
				'priority'  => 1,
				'enabled'   => true,
			),
		);
	}

	/**
	 * Get rules as JSON string.
	 *
	 * Returns the current rules formatted as JSON for the textarea.
	 *
	 * @since 1.0.0
	 * @return string JSON formatted rules.
	 */
	private function get_rules_json() {
		$rules = $this->get_tagging_rules();
		return json_encode( $rules, JSON_PRETTY_PRINT );
	}

	/**
	 * Get rule statistics.
	 *
	 * Returns statistics about rule usage and tagged orders.
	 *
	 * @since 1.0.0
	 * @return array Statistics array.
	 */
	private function get_rule_statistics() {
		$rules = $this->get_tagging_rules();
		
		// Count tagged orders
		$tagged_orders = get_posts( array(
			'post_type'      => 'shop_order',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_automated_tags',
					'compare' => 'EXISTS',
				),
			),
		) );

		// Get unique tags
		$unique_tags = array();
		foreach ( $tagged_orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$tags = $order->get_meta( '_b2bsk_automated_tags', true );
				if ( is_array( $tags ) ) {
					$unique_tags = array_merge( $unique_tags, $tags );
				}
			}
		}
		$unique_tags = array_unique( $unique_tags );

		return array(
			'total_rules'  => count( $rules ),
			'tagged_orders' => count( $tagged_orders ),
			'unique_tags'  => $unique_tags,
		);
	}

	/**
	 * Get tweak settings.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'enable_auto_tagging' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Auto-apply on New Orders', 'b2b-sales-kit' ),
				'description' => __( 'Automatically apply tags to new orders when they are created.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'tag_on_status_change' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Tag on Status Change', 'b2b-sales-kit' ),
				'description' => __( 'Re-evaluate tagging rules when order status changes.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'max_tags_per_order' => array(
				'type'        => 'number',
				'label'       => __( 'Maximum Tags per Order', 'b2b-sales-kit' ),
				'description' => __( 'Limit the number of automated tags that can be applied to a single order.', 'b2b-sales-kit' ),
				'default'     => 10,
				'min'         => 1,
				'max'         => 50,
			),
		);
	}
}
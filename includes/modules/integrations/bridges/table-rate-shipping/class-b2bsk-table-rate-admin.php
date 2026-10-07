<?php
/**
 * B2B Sales Kit Table Rate Admin Handler
 *
 * Handles admin UI extensions for table rate shipping integration,
 * including adding B2B group settings to shipping method configuration.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations\Bridges\TableRateShipping;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Table Rate Admin Class
 */
class B2BSK_Table_Rate_Admin {

	/**
	 * Plugin type
	 *
	 * @var string
	 */
	private $plugin_type;

	/**
	 * Constructor
	 *
	 * @param string $plugin_type Type of table rate plugin
	 */
	public function __construct( $plugin_type ) {
		$this->plugin_type = $plugin_type;
	}

	/**
	 * Initialize admin hooks
	 */
	public function init() {
		// Add settings to shipping method configuration
		add_filter( 'woocommerce_shipping_instance_form_fields_table_rate', array( $this, 'add_b2b_settings_fields' ), 10, 1 );
		add_filter( 'woocommerce_shipping_instance_form_fields_flexible_shipping', array( $this, 'add_b2b_settings_fields' ), 10, 1 );
		
		// Add custom settings section
		add_action( 'woocommerce_after_shipping_method_settings_table_rate', array( $this, 'render_b2b_settings_section' ), 10, 1 );
		add_action( 'woocommerce_after_shipping_method_settings_flexible_shipping', array( $this, 'render_b2b_settings_section' ), 10, 1 );
		
		// Save custom settings
		add_action( 'woocommerce_shipping_method_process_admin_options', array( $this, 'save_b2b_settings' ), 20 );
		
		// Add admin scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		
		// Add B2B column to shipping zones list
		add_filter( 'woocommerce_shipping_zone_shipping_methods_table_columns', array( $this, 'add_b2b_column' ), 10, 1 );
		add_action( 'woocommerce_shipping_zone_shipping_methods_table_column_b2b_groups', array( $this, 'render_b2b_column' ), 10, 2 );
		
		// Add meta box to group edit screen
		add_action( 'add_meta_boxes', array( $this, 'add_group_shipping_meta_box' ) );
		add_action( 'save_post_b2bsk_group', array( $this, 'save_group_shipping_settings' ), 10, 3 );
	}

	/**
	 * Add B2B settings fields to shipping method configuration
	 *
	 * @param array $fields Existing fields
	 * @return array Modified fields
	 */
	public function add_b2b_settings_fields( $fields ) {
		// Add enable B2B settings toggle
		$fields['enable_b2b_settings'] = array(
			'title'       => __( 'Enable B2B Group Settings', 'b2b-sales-kit' ),
			'type'        => 'checkbox',
			'description' => __( 'Enable group-specific shipping rates for B2B customers.', 'b2b-sales-kit' ),
			'default'     => 'no',
			'desc_tip'    => true,
		);

		return $fields;
	}

	/**
	 * Render B2B settings section
	 *
	 * @param object $instance Shipping method instance
	 */
	public function render_b2b_settings_section( $instance ) {
		if ( ! B2BSK_Helper::is_module_active( 'groups' ) ) {
			?>
			<div class="notice notice-warning inline">
				<p><?php esc_html_e( 'B2B Groups module must be active to configure group-specific shipping rates.', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
			return;
		}

		$instance_id = $instance->get_instance_id();
		$settings = $instance->get_instance_option( 'b2b_group_settings', array() );
		$enabled = $instance->get_instance_option( 'enable_b2b_settings', 'no' ) === 'yes';
		
		?>
		<div class="b2bsk-shipping-settings" style="<?php echo $enabled ? '' : 'display:none;'; ?>">
			<h3><?php esc_html_e( 'B2B Group Shipping Settings', 'b2b-sales-kit' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Configure shipping rates for specific B2B customer groups.', 'b2b-sales-kit' ); ?></p>
			
			<?php $this->render_group_settings_table( $instance_id, $settings ); ?>
		</div>

		<script type="text/javascript">
		jQuery(function($) {
			$('#woocommerce_<?php echo esc_attr( $instance->id ); ?>_enable_b2b_settings').on('change', function() {
				if ($(this).is(':checked')) {
					$('.b2bsk-shipping-settings').slideDown();
				} else {
					$('.b2bsk-shipping-settings').slideUp();
				}
			}).trigger('change');
		});
		</script>
		<?php
	}

	/**
	 * Render group settings table
	 *
	 * @param int   $instance_id Method instance ID
	 * @param array $settings Current settings
	 */
	private function render_group_settings_table( $instance_id, $settings ) {
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		if ( empty( $groups ) ) {
			echo '<p>' . esc_html__( 'No B2B groups found. Please create groups first.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		?>
		<table class="widefat b2bsk-group-shipping-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Group', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Rate Modifier', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Free Shipping Threshold', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Min Cost', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Max Cost', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Enabled', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $groups as $group ) : 
					$group_id = $group->ID;
					$group_settings = isset( $settings[ $group_id ] ) ? $settings[ $group_id ] : array();
					$field_prefix = "b2b_group_settings[{$group_id}]";
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $group->post_title ); ?></strong>
					</td>
					<td>
						<select name="<?php echo esc_attr( $field_prefix ); ?>[modifier][type]" class="b2b-modifier-type">
							<option value=""><?php esc_html_e( 'None', 'b2b-sales-kit' ); ?></option>
							<option value="percentage" <?php selected( isset( $group_settings['modifier']['type'] ) ? $group_settings['modifier']['type'] : '', 'percentage' ); ?>>
								<?php esc_html_e( 'Percentage', 'b2b-sales-kit' ); ?>
							</option>
							<option value="fixed" <?php selected( isset( $group_settings['modifier']['type'] ) ? $group_settings['modifier']['type'] : '', 'fixed' ); ?>>
								<?php esc_html_e( 'Fixed Amount', 'b2b-sales-kit' ); ?>
							</option>
							<option value="multiply" <?php selected( isset( $group_settings['modifier']['type'] ) ? $group_settings['modifier']['type'] : '', 'multiply' ); ?>>
								<?php esc_html_e( 'Multiply', 'b2b-sales-kit' ); ?>
							</option>
						</select>
						<input type="number" 
							name="<?php echo esc_attr( $field_prefix ); ?>[modifier][value]" 
							value="<?php echo isset( $group_settings['modifier']['value'] ) ? esc_attr( $group_settings['modifier']['value'] ) : ''; ?>"
							step="0.01"
							style="width: 80px;"
							placeholder="0"
						/>
					</td>
					<td>
						<input type="number" 
							name="<?php echo esc_attr( $field_prefix ); ?>[free_shipping_threshold]" 
							value="<?php echo isset( $group_settings['free_shipping_threshold'] ) ? esc_attr( $group_settings['free_shipping_threshold'] ) : ''; ?>"
							step="0.01"
							style="width: 100px;"
							placeholder="<?php esc_attr_e( 'None', 'b2b-sales-kit' ); ?>"
						/>
					</td>
					<td>
						<input type="number" 
							name="<?php echo esc_attr( $field_prefix ); ?>[min_cost]" 
							value="<?php echo isset( $group_settings['min_cost'] ) ? esc_attr( $group_settings['min_cost'] ) : ''; ?>"
							step="0.01"
							style="width: 80px;"
							placeholder="0"
						/>
					</td>
					<td>
						<input type="number" 
							name="<?php echo esc_attr( $field_prefix ); ?>[max_cost]" 
							value="<?php echo isset( $group_settings['max_cost'] ) ? esc_attr( $group_settings['max_cost'] ) : ''; ?>"
							step="0.01"
							style="width: 80px;"
							placeholder="∞"
						/>
					</td>
					<td>
						<input type="checkbox" 
							name="<?php echo esc_attr( $field_prefix ); ?>[enabled]" 
							value="1"
							<?php checked( ! empty( $group_settings['enabled'] ) ); ?>
						/>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		
		<p class="description">
			<?php esc_html_e( 'Rate Modifier: Percentage (-100 to 100), Fixed amount to add/subtract, or Multiplication factor.', 'b2b-sales-kit' ); ?><br>
			<?php esc_html_e( 'Free Shipping Threshold: Order total required for free shipping (leave empty for no threshold).', 'b2b-sales-kit' ); ?><br>
			<?php esc_html_e( 'Min/Max Cost: Limits for the final shipping cost after modifications.', 'b2b-sales-kit' ); ?>
		</p>
		<?php
	}

	/**
	 * Save B2B settings
	 *
	 * @param int $instance_id Shipping method instance ID
	 */
	public function save_b2b_settings( $instance_id ) {
		if ( isset( $_POST['b2b_group_settings'] ) && is_array( $_POST['b2b_group_settings'] ) ) {
			$settings = array();
			
			foreach ( $_POST['b2b_group_settings'] as $group_id => $group_settings ) {
				$group_id = absint( $group_id );
				
				// Validate and sanitize settings
				$settings[ $group_id ] = array(
					'enabled' => ! empty( $group_settings['enabled'] ),
					'modifier' => array(
						'type' => sanitize_text_field( $group_settings['modifier']['type'] ),
						'value' => floatval( $group_settings['modifier']['value'] ),
					),
					'free_shipping_threshold' => ! empty( $group_settings['free_shipping_threshold'] ) ? 
						floatval( $group_settings['free_shipping_threshold'] ) : '',
					'min_cost' => ! empty( $group_settings['min_cost'] ) ? 
						floatval( $group_settings['min_cost'] ) : '',
					'max_cost' => ! empty( $group_settings['max_cost'] ) ? 
						floatval( $group_settings['max_cost'] ) : '',
				);
			}
			
			// Save to method settings
			$method = WC_Shipping_Zones::get_shipping_method( $instance_id );
			if ( $method ) {
				$method->update_option( 'b2b_group_settings', $settings );
			}
		}
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}

		// Only on shipping tab
		if ( ! isset( $_GET['tab'] ) || 'shipping' !== $_GET['tab'] ) {
			return;
		}

		// Enqueue our admin styles
		wp_enqueue_style(
			'b2bsk-table-rate-admin',
			plugin_dir_url( __FILE__ ) . 'assets/admin-table-rate.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue our admin scripts
		wp_enqueue_script(
			'b2bsk-table-rate-admin',
			plugin_dir_url( __FILE__ ) . 'assets/admin-table-rate.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script( 'b2bsk-table-rate-admin', 'b2bsk_table_rate', array(
			'nonce' => wp_create_nonce( 'b2bsk_table_rate' ),
			'strings' => array(
				'confirm_reset' => __( 'Are you sure you want to reset all B2B group settings?', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * Add B2B column to shipping methods table
	 *
	 * @param array $columns Existing columns
	 * @return array Modified columns
	 */
	public function add_b2b_column( $columns ) {
		$columns['b2b_groups'] = __( 'B2B Groups', 'b2b-sales-kit' );
		return $columns;
	}

	/**
	 * Render B2B column content
	 *
	 * @param array  $item Method data
	 * @param string $method_id Method ID
	 */
	public function render_b2b_column( $item, $method_id ) {
		if ( ! B2BSK_Helper::is_module_active( 'groups' ) ) {
			echo '<span class="dashicons dashicons-minus"></span>';
			return;
		}

		$method = WC_Shipping_Zones::get_shipping_method( $item['instance_id'] );
		if ( ! $method ) {
			echo '<span class="dashicons dashicons-minus"></span>';
			return;
		}

		$enabled = $method->get_instance_option( 'enable_b2b_settings', 'no' ) === 'yes';
		$settings = $method->get_instance_option( 'b2b_group_settings', array() );
		
		if ( $enabled && ! empty( $settings ) ) {
			$active_groups = array_filter( $settings, function( $group_settings ) {
				return ! empty( $group_settings['enabled'] );
			} );
			
			$count = count( $active_groups );
			if ( $count > 0 ) {
				echo '<span class="b2b-groups-badge" style="background:#2ea2cc;color:#fff;padding:2px 8px;border-radius:3px;">';
				printf( _n( '%d group', '%d groups', $count, 'b2b-sales-kit' ), $count );
				echo '</span>';
			} else {
				echo '<span class="dashicons dashicons-minus"></span>';
			}
		} else {
			echo '<span class="dashicons dashicons-minus"></span>';
		}
	}

	/**
	 * Add meta box to group edit screen
	 *
	 * @param string $post_type Post type
	 */
	public function add_group_shipping_meta_box() {
		add_meta_box(
			'b2bsk_group_shipping',
			__( 'Shipping Settings', 'b2b-sales-kit' ),
			array( $this, 'render_group_shipping_meta_box' ),
			'b2bsk_group',
			'normal',
			'default'
		);
	}

	/**
	 * Render group shipping meta box
	 *
	 * @param WP_Post $post Group post object
	 */
	public function render_group_shipping_meta_box( $post ) {
		wp_nonce_field( 'b2bsk_group_shipping', 'b2bsk_group_shipping_nonce' );
		
		$settings = get_post_meta( $post->ID, '_b2bsk_shipping_settings', true );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		?>
		<div class="b2bsk-group-shipping-settings">
			<p><?php esc_html_e( 'Configure default shipping settings for this group. These can be overridden at the shipping method level.', 'b2b-sales-kit' ); ?></p>
			
			<table class="form-table">
				<tr>
					<th scope="row">
						<label><?php esc_html_e( 'Default Rate Modifier', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<select name="b2bsk_shipping[default_modifier][type]">
							<option value=""><?php esc_html_e( 'None', 'b2b-sales-kit' ); ?></option>
							<option value="percentage" <?php selected( isset( $settings['default_modifier']['type'] ) ? $settings['default_modifier']['type'] : '', 'percentage' ); ?>>
								<?php esc_html_e( 'Percentage', 'b2b-sales-kit' ); ?>
							</option>
							<option value="fixed" <?php selected( isset( $settings['default_modifier']['type'] ) ? $settings['default_modifier']['type'] : '', 'fixed' ); ?>>
								<?php esc_html_e( 'Fixed Amount', 'b2b-sales-kit' ); ?>
							</option>
						</select>
						<input type="number" 
							name="b2bsk_shipping[default_modifier][value]" 
							value="<?php echo isset( $settings['default_modifier']['value'] ) ? esc_attr( $settings['default_modifier']['value'] ) : ''; ?>"
							step="0.01"
							style="width: 100px;"
						/>
						<p class="description"><?php esc_html_e( 'Apply this modifier to all shipping methods by default.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label><?php esc_html_e( 'Free Shipping Threshold', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<input type="number" 
							name="b2bsk_shipping[free_shipping_threshold]" 
							value="<?php echo isset( $settings['free_shipping_threshold'] ) ? esc_attr( $settings['free_shipping_threshold'] ) : ''; ?>"
							step="0.01"
							class="regular-text"
						/>
						<p class="description"><?php esc_html_e( 'Order total required for free shipping for this group.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Save group shipping settings
	 *
	 * @param int     $post_id Post ID
	 * @param WP_Post $post Post object
	 * @param bool    $update Whether this is an update
	 */
	public function save_group_shipping_settings( $post_id, $post, $update ) {
		// Check nonce
		if ( ! isset( $_POST['b2bsk_group_shipping_nonce'] ) || 
		     ! wp_verify_nonce( $_POST['b2bsk_group_shipping_nonce'], 'b2bsk_group_shipping' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Save settings
		if ( isset( $_POST['b2bsk_shipping'] ) && is_array( $_POST['b2bsk_shipping'] ) ) {
			$settings = array();
			
			// Default modifier
			if ( isset( $_POST['b2bsk_shipping']['default_modifier'] ) ) {
				$settings['default_modifier'] = array(
					'type' => sanitize_text_field( $_POST['b2bsk_shipping']['default_modifier']['type'] ),
					'value' => floatval( $_POST['b2bsk_shipping']['default_modifier']['value'] ),
				);
			}
			
			// Free shipping threshold
			if ( isset( $_POST['b2bsk_shipping']['free_shipping_threshold'] ) ) {
				$settings['free_shipping_threshold'] = floatval( $_POST['b2bsk_shipping']['free_shipping_threshold'] );
			}
			
			update_post_meta( $post_id, '_b2bsk_shipping_settings', $settings );
			
			// Clear cache
			delete_transient( 'b2b_sales_kit_group_shipping_settings_' . $post_id );
		}
	}
}
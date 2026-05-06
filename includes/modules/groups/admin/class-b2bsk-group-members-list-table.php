<?php
/**
 * B2B Sales Kit Group Members List Table
 *
 * @package B2BSalesKit
 * @subpackage Groups
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Groups\Admin;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Ensure screen functions are available before loading WP_List_Table
if ( ! function_exists( '\\convert_to_screen' ) ) {
	require_once ABSPATH . 'wp-admin/includes/screen.php';
}

// Load WordPress List Table class if not loaded
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Group Members List Table class.
 *
 * Extends WP_List_Table to display group members with proper WordPress styling.
 *
 * @since 1.0.0
 */
class B2BSK_Group_Members_List_Table extends \WP_List_Table {

	/**
	 * The group ID being displayed.
	 *
	 * @var int|string
	 */
	private $group_id = 0;

	/**
	 * Whether this is B2C group.
	 *
	 * @var bool
	 */
	private $is_b2c = false;

	/**
	 * Constructor.
	 *
	 * @param int|string $group_id Group ID or 'b2c'.
	 * @param bool       $is_b2c   Whether this is B2C group.
	 */
	public function __construct( $group_id = 0, $is_b2c = false ) {
		$this->group_id = $group_id;
		$this->is_b2c = $is_b2c;

		parent::__construct( array(
			'singular' => 'member',
			'plural'   => 'members',
			'ajax'     => true,
		) );
	}

	/**
	 * Get columns for the table.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'          => '<input type="checkbox" />',
			'name'        => __( 'Customer Name', 'b2b-sales-kit' ),
			'email'       => __( 'Email', 'b2b-sales-kit' ),
			'total_spent' => __( 'Total Spent', 'b2b-sales-kit' ),
			'orders'      => __( 'Orders', 'b2b-sales-kit' ),
			'last_active' => __( 'Last Active', 'b2b-sales-kit' ),
			'date_added'  => __( 'Date Added', 'b2b-sales-kit' ),
		);

		return apply_filters( 'b2bsk_group_members_list_table_columns', $columns, $this->group_id );
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'name'        => array( 'display_name', false ),
			'email'       => array( 'user_email', false ),
			'total_spent' => array( 'total_spent', false ),
			'orders'      => array( 'order_count', false ),
			'last_active' => array( 'last_active', false ),
			'date_added'  => array( 'date_added', false ),
		);
	}

	/**
	 * Get bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		if ( $this->is_b2c ) {
			return array(
				'move_to_b2b' => __( 'Move to B2B Group', 'b2b-sales-kit' ),
			);
		}
		
		return array(
			'remove_from_group' => __( 'Remove from Group', 'b2b-sales-kit' ),
		);
	}

	/**
	 * Column checkbox.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="member[]" value="%s" />',
			esc_attr( $item['ID'] )
		);
	}

	/**
	 * Column name.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_name( $item ) {
		$actions = array(
			'edit' => sprintf(
				'<a href="%s" target="_blank">%s</a>',
				esc_url( get_edit_user_link( $item['ID'] ) ),
				__( 'Edit User', 'b2b-sales-kit' )
			),
			'remove' => sprintf(
				'<a href="#" class="remove-member" data-user-id="%s" data-nonce="%s">%s</a>',
				esc_attr( $item['ID'] ),
				esc_attr( wp_create_nonce( 'remove_member_' . $item['ID'] ) ),
				__( 'Remove from Group', 'b2b-sales-kit' )
			),
		);

		$actions = apply_filters( 'b2bsk_group_member_row_actions', $actions, $item, $this->group_id );

		return sprintf(
			'<strong><a href="%s" target="_blank">%s</a></strong>%s',
			esc_url( get_edit_user_link( $item['ID'] ) ),
			esc_html( $item['display_name'] ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Column email.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_email( $item ) {
		return sprintf(
			'<a href="mailto:%s">%s</a>',
			esc_attr( $item['user_email'] ),
			esc_html( $item['user_email'] )
		);
	}

	/**
	 * Column total spent.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_total_spent( $item ) {
		return wc_price( $item['total_spent'] );
	}

	/**
	 * Column orders.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_orders( $item ) {
		$orders_count = $item['order_count'];
		if ( $orders_count > 0 ) {
			$orders_url = admin_url( 'edit.php?post_type=shop_order&_customer_user=' . $item['ID'] );
			return sprintf(
				'<a href="%s" target="_blank">%d</a>',
				esc_url( $orders_url ),
				$orders_count
			);
		}
		return '0';
	}

	/**
	 * Column last active.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_last_active( $item ) {
		if ( ! empty( $item['last_active'] ) ) {
			return sprintf(
				'<span title="%s">%s</span>',
				esc_attr( $item['last_active'] ),
				esc_html( human_time_diff( strtotime( $item['last_active'] ) ) . ' ' . __( 'ago', 'b2b-sales-kit' ) )
			);
		}
		return '<span class="na">&mdash;</span>';
	}

	/**
	 * Column date added.
	 *
	 * @param array $item Item data.
	 * @return string
	 */
	public function column_date_added( $item ) {
		return sprintf(
			'<span title="%s">%s</span>',
			esc_attr( $item['date_added'] ),
			esc_html( date_i18n( 'M d, Y', strtotime( $item['date_added'] ) ) )
		);
	}

	/**
	 * Default column output.
	 *
	 * @param array  $item        Item data.
	 * @param string $column_name Column name.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return apply_filters( 'b2bsk_group_members_list_table_column_' . $column_name, '', $item, $this->group_id );
	}

	/**
	 * Prepare items for display.
	 */
	public function prepare_items() {
		// This method is required by WP_List_Table but data will be loaded via AJAX
		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);

		$this->items = array();
	}

	/**
	 * Display when no items found.
	 */
	public function no_items() {
		if ( $this->is_b2c ) {
			esc_html_e( 'No retail customers found. All customers may already be assigned to B2B groups.', 'b2b-sales-kit' );
		} else {
			esc_html_e( 'No members found in this group.', 'b2b-sales-kit' );
		}
	}

	/**
	 * Generate the table navigation above or below the table.
	 *
	 * @param string $which Position of the navigation.
	 */
	protected function display_tablenav( $which ) {
		if ( 'top' === $which ) {
			?>
			<div class="tablenav top">
				<div class="alignleft actions bulkactions">
					<?php $this->bulk_actions( $which ); ?>
				</div>
				<div class="alignright actions">
					<input type="search" id="member-search" class="member-search" placeholder="<?php esc_attr_e( 'Search members...', 'b2b-sales-kit' ); ?>" />
					<button type="button" class="button" id="member-search-btn"><?php esc_html_e( 'Search', 'b2b-sales-kit' ); ?></button>
				</div>
				<br class="clear" />
			</div>
			<?php
		} else {
			?>
			<div class="tablenav bottom">
				<div class="tablenav-pages" id="members-pagination">
					<!-- Pagination will be populated via AJAX -->
				</div>
				<br class="clear" />
			</div>
			<?php
		}
	}

	/**
	 * Display the list table.
	 */
	public function display() {
		$this->prepare_items();
		?>
		<div class="wrap">
			<?php $this->display_tablenav( 'top' ); ?>
			<table class="wp-list-table <?php echo esc_attr( implode( ' ', $this->get_table_classes() ) ); ?>">
				<thead>
					<?php $this->print_column_headers(); ?>
				</thead>
				<tbody id="the-list" data-wp-lists="list:<?php echo esc_attr( $this->_args['singular'] ); ?>">
					<tr class="no-items">
						<td class="colspanchange" colspan="<?php echo esc_attr( count( $this->get_columns() ) ); ?>">
							<span class="loading"><?php esc_html_e( 'Loading members...', 'b2b-sales-kit' ); ?></span>
						</td>
					</tr>
				</tbody>
			</table>
			<?php $this->display_tablenav( 'bottom' ); ?>
		</div>
		<?php
	}
}
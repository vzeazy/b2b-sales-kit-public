<?php
/**
 * Shortcodes Module
 *
 * Handles all B2B Sales Kit shortcodes for content visibility and functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Shortcodes
 */

namespace B2BSalesKit\Shortcodes;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Shortcodes Module class.
 */
class B2BSK_Shortcodes_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the module.
	 */
	public function init() {
		$this->register_shortcodes();
	}

	/**
	 * Register all shortcodes.
	 */
	private function register_shortcodes() {
		add_shortcode( 'b2bsk_debug', array( $this, 'debug_shortcode' ) );
		add_shortcode( 'b2bsk_content', array( $this, 'content_shortcode' ) );
		add_shortcode( 'b2bsk_registration_form', array( $this, 'registration_form_shortcode' ) );
		add_shortcode( 'b2bsk_login_form', array( $this, 'login_form_shortcode' ) );
		add_shortcode( 'b2bsk_bulkorder', array( $this, 'bulk_order_shortcode' ) );
		add_shortcode( 'b2bsk_purchaselists', array( $this, 'purchase_lists_shortcode' ) );
		add_shortcode( 'b2bsk_offers', array( $this, 'offers_shortcode' ) );
		add_shortcode( 'b2bsk_quote_request_form', array( $this, 'quote_request_form_shortcode' ) );
		add_shortcode( 'b2bsk_variations_table', array( $this, 'variations_table_shortcode' ) );
	}

	/**
	 * Debug shortcode to test if shortcodes are working.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Debug message.
	 */
	public function debug_shortcode( $atts ) {
		return '<div style="background: yellow; padding: 10px; border: 2px solid red;">B2B Sales Kit shortcodes are working! Time: ' . current_time( 'mysql' ) . '</div>';
	}

	/**
	 * Content visibility shortcode.
	 *
	 * @param array  $atts    Shortcode attributes.
	 * @param string $content Shortcode content.
	 * @return string Rendered content or empty string.
	 */
	public function content_shortcode( $atts, $content = '' ) {
		$atts = shortcode_atts( array(
			'show_to' => '',
		), $atts, 'b2bsk_content' );

		if ( empty( $atts['show_to'] ) ) {
			return do_shortcode( $content );
		}

		// Parse show_to conditions.
		$conditions = array_map( 'trim', explode( ',', $atts['show_to'] ) );
		$user_id = get_current_user_id();
		$show_content = false;

		foreach ( $conditions as $condition ) {
			if ( $this->evaluate_visibility_condition( $condition, $user_id ) ) {
				$show_content = true;
				break;
			}
		}

		return $show_content ? do_shortcode( $content ) : '';
	}

	/**
	 * Evaluate a visibility condition.
	 *
	 * @param string $condition Condition to evaluate.
	 * @param int    $user_id   Current user ID.
	 * @return bool True if condition is met.
	 */
	private function evaluate_visibility_condition( $condition, $user_id ) {
		// Handle special conditions.
		switch ( $condition ) {
			case 'b2c':
				return ! \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );
			
			case 'b2b':
				return \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );
			
			case 'loggedout':
				return ! is_user_logged_in();
			
			case 'loggedin':
				return is_user_logged_in();
		}

		// Handle group IDs (format: b2bsk_group_123).
		if ( strpos( $condition, 'b2bsk_group_' ) === 0 ) {
			$group_id = str_replace( 'b2bsk_group_', '', $condition );
			$user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
			return $group_id == $user_group;
		}

		// Handle product purchases (format: bought_product_123).
		if ( strpos( $condition, 'bought_product_' ) === 0 ) {
			$product_id = str_replace( 'bought_product_', '', $condition );
			return $this->user_bought_product( $user_id, $product_id );
		}

		// Handle specific usernames.
		if ( $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( $user && $user->user_login === $condition ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if user bought a specific product.
	 *
	 * @param int $user_id    User ID.
	 * @param int $product_id Product ID.
	 * @return bool True if user bought the product.
	 */
	private function user_bought_product( $user_id, $product_id ) {
		if ( ! $user_id || ! $product_id ) {
			return false;
		}

		// Check cache first
		$cache_key = "b2bsk_user_bought_{$user_id}_{$product_id}";
		$cached_result = get_transient( $cache_key );
		
		if ( false !== $cached_result ) {
			return (bool) $cached_result;
		}

		// Get user's purchased product IDs from cache or calculate
		$purchased_products = $this->get_user_purchased_products( $user_id );
		
		// Check if the specific product was purchased
		$result = in_array( $product_id, $purchased_products );
		
		// Cache the result for 4 hours
		set_transient( $cache_key, $result ? 1 : 0, 4 * HOUR_IN_SECONDS );
		
		return $result;
	}

	/**
	 * Get all product IDs purchased by a user (with caching).
	 *
	 * @param int $user_id User ID.
	 * @return array Array of purchased product IDs.
	 */
	private function get_user_purchased_products( $user_id ) {
		if ( ! $user_id ) {
			return array();
		}

		// Check cache first
		$cache_key = "b2bsk_user_purchases_{$user_id}";
		$cached_products = get_transient( $cache_key );
		
		if ( false !== $cached_products ) {
			return $cached_products;
		}

		$purchased_products = array();
		
		$orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'status'      => array( 'wc-completed' ),
			'limit'       => -1,
			'return'      => 'ids',
		) );

		foreach ( $orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_product_id();
				$variation_id = $item->get_variation_id();
				
				if ( $product_id ) {
					$purchased_products[] = $product_id;
				}
				
				if ( $variation_id ) {
					$purchased_products[] = $variation_id;
				}
			}
		}

		// Remove duplicates
		$purchased_products = array_unique( $purchased_products );
		
		// Cache for 4 hours
		set_transient( $cache_key, $purchased_products, 4 * HOUR_IN_SECONDS );
		
		return $purchased_products;
	}

	/**
	 * Clear user purchase cache when order status changes.
	 *
	 * @param int $user_id User ID.
	 */
	public static function clear_user_purchase_cache( $user_id ) {
		if ( ! $user_id ) {
			return;
		}

		// Clear all related transients
		global $wpdb;
		
		$pattern = '_transient_b2b_sales_kit_user_bought_' . $user_id . '_%';
		$wpdb->query( $wpdb->prepare( 
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 
			$pattern 
		) );
		
		$timeout_pattern = '_transient_timeout_b2b_sales_kit_user_bought_' . $user_id . '_%';
		$wpdb->query( $wpdb->prepare( 
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 
			$timeout_pattern 
		) );
		
		// Clear the purchased products cache
		delete_transient( "b2bsk_user_purchases_{$user_id}" );
	}

	/**
	 * Registration form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered registration form.
	 */
	public function registration_form_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'role_id' => '',
		), $atts, 'b2bsk_registration_form' );

		// Set global flag for role pre-selection.
		if ( ! empty( $atts['role_id'] ) ) {
			global $b2bsk_preselected_role;
			$b2bsk_preselected_role = absint( $atts['role_id'] );
		}

		// Check if WooCommerce is active
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '<p style="color: red;">' . esc_html__( 'WooCommerce is not active.', 'b2b-sales-kit' ) . '</p>';
		}

		// Check if user is already logged in
		if ( is_user_logged_in() ) {
			return '<p>' . esc_html__( 'You are already logged in.', 'b2b-sales-kit' ) . ' <a href="' . esc_url( wc_get_account_endpoint_url( 'dashboard' ) ) . '">' . esc_html__( 'Go to your account', 'b2b-sales-kit' ) . '</a></p>';
		}

		// Check if WooCommerce registration is enabled on the "My Account" page
		if ( 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			return '<p style="color: orange;">' . esc_html__( 'Registration is currently disabled. Please contact the site administrator.', 'b2b-sales-kit' ) . '</p>';
		}

		ob_start();
		
		// Use WooCommerce's own template for this. It handles all the hooks correctly.
		// This is the standard and safe way to display the registration form.
		wc_get_template( 'myaccount/form-login.php', array( 'form' => 'register' ) );

		// After getting the template, we can use JS to hide the login part if we want a register-only form.
		?>
		<script>
			jQuery(document).ready(function($) {
				// Assumes the template is inside a standard WooCommerce container.
				// This script makes the shortcode effectively a "register-only" form.
				var $container = $('#customer_login');
				if ($container.length) {
					$container.find('.u-column1, .col-1').not(':has(.register)').hide(); // Hide login column
					$container.find('.u-column2, .col-2').css({ 'width': '100%', 'float': 'none' }); // Expand register column
				}
			});
		</script>
		<?php

		return ob_get_clean();
	}

	/**
	 * Login form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered login form.
	 */
	public function login_form_shortcode( $atts ) {
		ob_start();
		woocommerce_output_auth_header();
		woocommerce_get_template( 'myaccount/form-login.php' );
		return ob_get_clean();
	}

	/**
	 * Bulk order shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered bulk order form.
	 */
	public function bulk_order_shortcode( $atts ) {
		// Use centralized access pattern for optional module functionality
		return \B2BSalesKit\Core\B2BSK_Helper::call_module_method( 
			'bulkorder', 
			'render_shortcode', 
			array( $atts ), 
			'<p>' . esc_html__( 'Bulk order form is not available.', 'b2b-sales-kit' ) . '</p>'
		);
	}

	/**
	 * Purchase lists shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered purchase lists.
	 */
	public function purchase_lists_shortcode( $atts ) {
		// Use centralized access pattern for optional module functionality
		return \B2BSalesKit\Core\B2BSK_Helper::call_module_method( 
			'purchaselists', 
			'render_shortcode', 
			array( $atts ), 
			'<p>' . esc_html__( 'Purchase lists are not available.', 'b2b-sales-kit' ) . '</p>'
		);
	}

	/**
	 * Offers shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered offers.
	 */
	public function offers_shortcode( $atts ) {
		// Check if offers module is active
		if ( ! $this->is_module_active( 'offers' ) ) {
			return '<p>' . esc_html__( 'Special offers are not available.', 'b2b-sales-kit' ) . '</p>';
		}

		$atts = shortcode_atts( array(
			'id' => '',
		), $atts, 'b2bsk_offers' );

		if ( ! empty( $atts['id'] ) ) {
			return $this->render_single_offer( $atts['id'] );
		}

		return $this->render_offers_list();
	}

	/**
	 * Render a single offer.
	 *
	 * @param int $offer_id Offer ID.
	 * @return string Rendered offer.
	 */
	private function render_single_offer( $offer_id ) {
		$offer = get_post( $offer_id );
		
		if ( ! $offer || 'b2bsk_offer' !== $offer->post_type ) {
			return '<p>' . esc_html__( 'Offer not found.', 'b2b-sales-kit' ) . '</p>';
		}

		// Check visibility.
		if ( ! $this->is_offer_visible_to_user( $offer_id ) ) {
			return '';
		}

		ob_start();
		?>
		<div class="b2bsk-offer single-offer">
			<h3><?php echo esc_html( $offer->post_title ); ?></h3>
			<div class="offer-content">
				<?php echo wp_kses_post( $offer->post_content ); ?>
			</div>
			<div class="offer-details">
				<?php $this->render_offer_details( $offer_id ); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render offers list.
	 *
	 * @return string Rendered offers list.
	 */
	private function render_offers_list() {
		$user_id = get_current_user_id();
		$user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );

		$args = array(
			'post_type'      => 'b2bsk_offer',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'     => '_b2bsk_offer_visibility',
					'value'   => 'all',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_offer_groups',
					'value'   => $user_group,
					'compare' => 'LIKE',
				),
			),
		);

		$offers = get_posts( $args );

		if ( empty( $offers ) ) {
			return '<p>' . esc_html__( 'No offers available.', 'b2b-sales-kit' ) . '</p>';
		}

		ob_start();
		?>
		<div class="b2bsk-offers-list">
			<?php foreach ( $offers as $offer ) : ?>
				<div class="b2bsk-offer list-item">
					<h4><?php echo esc_html( $offer->post_title ); ?></h4>
					<div class="offer-excerpt">
						<?php echo wp_kses_post( wp_trim_words( $offer->post_content, 30 ) ); ?>
					</div>
					<div class="offer-actions">
						<a href="<?php echo esc_url( get_permalink( $offer->ID ) ); ?>" class="button">
							<?php esc_html_e( 'View Offer', 'b2b-sales-kit' ); ?>
						</a>
						<?php $this->render_offer_add_to_cart_button( $offer->ID ); ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Check if offer is visible to current user.
	 *
	 * @param int $offer_id Offer ID.
	 * @return bool True if visible.
	 */
	private function is_offer_visible_to_user( $offer_id ) {
		$visibility = get_post_meta( $offer_id, '_b2bsk_offer_visibility', true );
		
		if ( 'all' === $visibility ) {
			return true;
		}

		$user_id = get_current_user_id();
		$user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
		$allowed_groups = get_post_meta( $offer_id, '_b2bsk_offer_groups', true );

		if ( is_array( $allowed_groups ) && in_array( $user_group, $allowed_groups, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Render offer details.
	 *
	 * @param int $offer_id Offer ID.
	 */
	private function render_offer_details( $offer_id ) {
		$offer_items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		$offer_price = get_post_meta( $offer_id, '_b2bsk_offer_price', true );

		if ( ! empty( $offer_items ) && is_array( $offer_items ) ) {
			echo '<h5>' . esc_html__( 'Included Items:', 'b2b-sales-kit' ) . '</h5>';
			echo '<ul class="offer-items">';
			
			foreach ( $offer_items as $item ) {
				$product = wc_get_product( $item['product_id'] );
				if ( $product ) {
					echo '<li>' . esc_html( $product->get_name() ) . ' × ' . esc_html( $item['quantity'] ) . '</li>';
				}
			}
			
			echo '</ul>';
		}

		if ( ! empty( $offer_price ) ) {
			echo '<div class="offer-price">';
			echo '<strong>' . esc_html__( 'Special Price:', 'b2b-sales-kit' ) . ' ' . wc_price( $offer_price ) . '</strong>';
			echo '</div>';
		}
	}

	/**
	 * Render add to cart button for offer.
	 *
	 * @param int $offer_id Offer ID.
	 */
	private function render_offer_add_to_cart_button( $offer_id ) {
		$offer_items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		
		if ( empty( $offer_items ) ) {
			return;
		}

		?>
		<button type="button" class="button add-offer-to-cart" data-offer-id="<?php echo esc_attr( $offer_id ); ?>">
			<?php esc_html_e( 'Add to Cart', 'b2b-sales-kit' ); ?>
		</button>
		<?php
	}

	/**
	 * Quote request form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered quote request form.
	 */
	public function quote_request_form_shortcode( $atts ) {
		// Use centralized access pattern for optional module functionality
		return \B2BSalesKit\Core\B2BSK_Helper::call_module_method( 
			'quotes', 
			'render_quote_form_shortcode', 
			array( $atts ), 
			'<p>' . esc_html__( 'Quote request form is not available.', 'b2b-sales-kit' ) . '</p>'
		);
	}

	/**
	 * Variations table shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered variations table.
	 */
	public function variations_table_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'product_id'    => '',
			'width'         => '',
			'style'         => '',
			'hidecolumns'   => '',
		), $atts, 'b2bsk_variations_table' );

		// Convert this to a bulk order shortcode with specific parameters.
		$bulk_order_atts = array(
			'theme'        => 'cream',
			'product_list' => $atts['product_id'],
			'multiselect'  => 'yes',
		);

		return $this->bulk_order_shortcode( $bulk_order_atts );
	}

	/**
	 * Get preselected registration role.
	 *
	 * @return string Role ID or empty string.
	 */
	public function get_preselected_role() {
		global $b2bsk_preselected_role;
		return $b2bsk_preselected_role ?? '';
	}

	/**
	 * Check if role dropdown should be hidden.
	 *
	 * @return bool True if should be hidden.
	 */
	public function should_hide_role_dropdown() {
		return ! empty( $this->get_preselected_role() );
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Shortcodes', 'b2b-sales-kit' );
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
		return array(); // Shortcodes has no dependencies
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// Nothing special needed for shortcodes activation
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
	 */
	public function deactivate() {
		// Nothing special needed for shortcodes deactivation
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active, false otherwise.
	 */
	private function is_module_active( $module_id ) {
		return \B2BSalesKit\Core\B2BSK_Helper::is_module_active( $module_id );
	}
}
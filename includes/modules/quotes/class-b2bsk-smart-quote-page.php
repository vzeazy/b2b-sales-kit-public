<?php
/**
 * Smart Quote Page Engine
 *
 * Handles dynamic quote page functionality that adapts to different contexts:
 * - Cart-based quotes (from cart items)
 * - Product-based quotes (from single product)
 * - General quotes (no specific items)
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

/**
 * Smart Quote Page class.
 */
class B2BSK_Smart_Quote_Page {

	/**
	 * Detected context for the quote page.
	 *
	 * @var string 'cart', 'product', or 'general'
	 */
	private $context;

	/**
	 * Items associated with the quote context.
	 *
	 * @var array
	 */
	private $items;

	/**
	 * Settings for the quote system.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Initialize the smart quote page.
	 */
	public function init() {
		add_action( 'init', array( $this, 'setup_rewrite_rules' ) );
		add_action( 'wp', array( $this, 'handle_quote_page_request' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_quote_page_assets' ) );
		
		// Hook into WordPress template hierarchy
		add_filter( 'template_include', array( $this, 'load_quote_page_template' ) );
		
		// Add activation hook to flush rewrite rules
		register_activation_hook( B2B_SALES_KIT_PLUGIN_FILE, array( $this, 'activate_rewrite_rules' ) );
		register_deactivation_hook( B2B_SALES_KIT_PLUGIN_FILE, array( $this, 'deactivate_rewrite_rules' ) );
		
		// Flush rewrite rules if needed
		add_action( 'wp_loaded', array( $this, 'maybe_flush_rewrite_rules' ) );
	}

	/**
	 * Setup rewrite rules for clean quote URLs.
	 */
	public function setup_rewrite_rules() {
		add_rewrite_rule( '^request-quote/?$', 'index.php?b2bsk_quote_page=1', 'top' );
		add_rewrite_tag( '%b2bsk_quote_page%', '([^&]+)' );
	}

	/**
	 * Handle quote page requests and detect context.
	 */
	public function handle_quote_page_request() {
		$quote_page_var = get_query_var( 'b2bsk_quote_page' );
		
		// Debug logging
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			global $wp_query;
			error_log( 'B2B Sales Kit Smart Quote Debug: ' . print_r( array(
				'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
				'query_var' => $quote_page_var,
				'all_query_vars' => $wp_query->query_vars ?? array()
			), true ) );
		}
		
		if ( ! $quote_page_var ) {
			return;
		}

		// Initialize context detection
		$this->detect_context();
		$this->load_settings();
		
		// Set up WordPress to treat this as a page
		global $wp_query;
		$wp_query->is_page = true;
		$wp_query->is_singular = true;
		$wp_query->is_home = false;
		$wp_query->is_archive = false;
		$wp_query->is_category = false;
	}

	/**
	 * Detect the context of the quote request.
	 */
	private function detect_context() {
		if ( isset( $_GET['from'] ) && $_GET['from'] === 'cart' ) {
			$this->context = 'cart';
			$this->items = $this->decode_cart_items( $_GET['items'] ?? '' );
		} elseif ( isset( $_GET['product'] ) ) {
			$this->context = 'product';
			$this->items = $this->build_product_item( 
				absint( $_GET['product'] ), 
				absint( $_GET['qty'] ?? 1 ),
				absint( $_GET['variation'] ?? 0 )
			);
		} else {
			$this->context = 'general';
			$this->items = array();
		}
		
		// Debug logging for context detection
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit Smart Quote Context Debug:' );
			error_log( 'Context: ' . $this->context );
			error_log( 'Items count: ' . count( $this->items ) );
			error_log( 'Items: ' . print_r( $this->items, true ) );
			error_log( 'URL params: ' . print_r( $_GET, true ) );
		}
	}

	/**
	 * Load quote system settings.
	 */
	private function load_settings() {
		$this->settings = get_option( 'b2b_sales_kit_quotes_settings', array() );
	}

	/**
	 * Decode cart items from URL parameter.
	 *
	 * @param string $encoded_items Base64 encoded cart items.
	 * @return array Decoded cart items.
	 */
	private function decode_cart_items( $encoded_items ) {
		// If items are passed via URL, decode them
		if ( ! empty( $encoded_items ) ) {
			$decoded = base64_decode( $encoded_items );
			$items = json_decode( $decoded, true );

			if ( is_array( $items ) ) {
				return $items;
			}
		}

		// Fallback: If no items passed but context is cart, get current cart items
		if ( function_exists( 'WC' ) && WC() && WC()->cart && ! WC()->cart->is_empty() ) {
			return $this->get_current_cart_items();
		}

		return array();
	}

	/**
	 * Get current cart items for quote context.
	 *
	 * @return array Current cart items formatted for quotes.
	 */
	private function get_current_cart_items() {
		$cart_items = array();
		
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'];
			$cart_items[] = array(
				'cart_key'     => $cart_item_key,
				'product_id'   => $cart_item['product_id'],
				'variation_id' => $cart_item['variation_id'] ?? 0,
				'product_name' => $product->get_name(),
				'quantity'     => $cart_item['quantity'],
				'price'        => $cart_item['line_total'] / $cart_item['quantity'], // Get actual cart price
				'total'        => $cart_item['line_total'],
			);
		}

		return $cart_items;
	}

	/**
	 * Build product item array from URL parameters.
	 *
	 * @param int $product_id Product ID.
	 * @param int $quantity   Quantity.
	 * @param int $variation_id Variation ID (if applicable).
	 * @return array Product item array.
	 */
	private function build_product_item( $product_id, $quantity, $variation_id = 0 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}

		$item = array(
			'product_id'   => $product_id,
			'product_name' => $product->get_name(),
			'quantity'     => $quantity,
			'price'        => $product->get_price(),
		);

		if ( $variation_id && $product->is_type( 'variable' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation ) {
				$item['variation_id'] = $variation_id;
				$item['product_name'] = $variation->get_name();
				$item['price'] = $variation->get_price();
				$item['variation_attributes'] = $variation->get_variation_attributes();
			}
		}

		$item['total'] = $item['price'] * $quantity;

		return array( $item );
	}

	/**
	 * Load the quote page template.
	 *
	 * @param string $template Current template path.
	 * @return string Template path to use.
	 */
	public function load_quote_page_template( $template ) {
		if ( ! get_query_var( 'b2bsk_quote_page' ) ) {
			return $template;
		}

		// Look for theme override first
		$theme_template = locate_template( array( 'b2b-sales-kit/smart-quote-page.php' ) );
		if ( $theme_template ) {
			return $theme_template;
		}

		// Use plugin template
		$plugin_template = __DIR__ . '/templates/smart-quote-page.php';
		if ( file_exists( $plugin_template ) ) {
			return $plugin_template;
		}

		// Fallback to generating content dynamically
		add_action( 'wp_head', array( $this, 'output_quote_page_head' ) );
		add_action( 'wp_footer', array( $this, 'output_quote_page_content' ) );

		return $template;
	}

	/**
	 * Output quote page head content.
	 */
	public function output_quote_page_head() {
		echo '<title>' . esc_html( $this->get_page_title() ) . '</title>';
		echo '<meta name="robots" content="noindex,nofollow">';
	}

	/**
	 * Output quote page content when no template is found.
	 */
	public function output_quote_page_content() {
		// Override the entire page content
		ob_start();
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'b2bsk-quote-page context-' . esc_attr( $this->context ) ); ?>>
			<div class="b2bsk-quote-page-wrapper">
				<?php echo $this->render_quote_page_content(); ?>
			</div>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		$content = ob_get_clean();
		
		// Clear any previous output and display our content
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		echo $content;
		exit;
	}

	/**
	 * Render the complete quote page content.
	 *
	 * @return string HTML content for the quote page.
	 */
	public function render_quote_page_content() {
		ob_start();
		?>
		<div class="b2bsk-smart-quote-page context-<?php echo esc_attr( $this->context ); ?>">
			<?php echo $this->render_context_header(); ?>
			<?php echo $this->render_items_section(); ?>
			<?php echo $this->render_quote_form(); ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render context-specific header.
	 *
	 * @return string HTML for the header section.
	 */
	private function render_context_header() {
		ob_start();
		?>
		<header class="quote-page-header">
			<h1><?php echo esc_html( $this->get_page_title() ); ?></h1>
			<?php echo $this->get_context_description(); ?>
		</header>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get page title based on context.
	 *
	 * @return string Page title.
	 */
	private function get_page_title() {
		switch ( $this->context ) {
			case 'cart':
				return __( 'Request Quote for Cart Items', 'b2b-sales-kit' );
			case 'product':
				return __( 'Request Quote for Product', 'b2b-sales-kit' );
			default:
				return __( 'Request a Quote', 'b2b-sales-kit' );
		}
	}

	/**
	 * Get context-specific description.
	 *
	 * @return string HTML description.
	 */
	private function get_context_description() {
		switch ( $this->context ) {
			case 'cart':
				return '<p>' . esc_html__( 'Please review the items below and provide your requirements for a custom quote.', 'b2b-sales-kit' ) . '</p>';
			case 'product':
				return '<p>' . esc_html__( 'Request a custom quote for this product with your specific requirements.', 'b2b-sales-kit' ) . '</p>';
			default:
				return '<p>' . esc_html__( 'Tell us about your requirements and we will provide you with a custom quote.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Render items section.
	 *
	 * @return string HTML for items section.
	 */
	private function render_items_section() {
		if ( empty( $this->items ) ) {
			return $this->render_general_product_selection();
		}

		ob_start();
		?>
		<section class="quote-items-section">
			<h2><?php esc_html_e( 'Items for Quote', 'b2b-sales-kit' ); ?></h2>
			<div class="quote-items-list">
				<?php foreach ( $this->items as $item ) : ?>
					<div class="quote-item">
						<?php echo $this->render_quote_item( $item ); ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a single quote item.
	 *
	 * @param array $item Item data.
	 * @return string HTML for the item.
	 */
	private function render_quote_item( $item ) {
		$product = wc_get_product( $item['product_id'] ?? 0 );
		
		ob_start();
		?>
		<div class="item-details">
			<?php if ( $product && $product->get_image_id() ) : ?>
				<div class="item-image">
					<?php echo wp_get_attachment_image( $product->get_image_id(), 'thumbnail' ); ?>
				</div>
			<?php endif; ?>
			
			<div class="item-info">
				<h3 class="item-name"><?php echo esc_html( $item['product_name'] ?? __( 'Unknown Product', 'b2b-sales-kit' ) ); ?></h3>
				
				<?php if ( ! empty( $item['variation_attributes'] ) ) : ?>
					<div class="item-variations">
						<?php foreach ( $item['variation_attributes'] as $attribute => $value ) : ?>
							<span class="variation-detail">
								<strong><?php echo esc_html( wc_attribute_label( $attribute ) ); ?>:</strong>
								<?php echo esc_html( $value ); ?>
							</span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				
				<div class="item-meta">
					<span class="quantity"><?php esc_html_e( 'Quantity:', 'b2b-sales-kit' ); ?> <?php echo esc_html( $item['quantity'] ?? 1 ); ?></span>
					<?php if ( isset( $item['price'] ) && $item['price'] > 0 ) : ?>
						<span class="price"><?php esc_html_e( 'Price:', 'b2b-sales-kit' ); ?> <?php echo wc_price( $item['price'] ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render general product selection for general quotes.
	 *
	 * @return string HTML for product selection.
	 */
	private function render_general_product_selection() {
		ob_start();
		?>
		<section class="quote-product-selection">
			<h2><?php esc_html_e( 'Product Selection (Optional)', 'b2b-sales-kit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'You can browse and select specific products for your quote, or simply describe your requirements in the form below.', 'b2b-sales-kit' ); ?></p>
			
			<div class="product-selection-actions">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" class="button browse-products">
					<?php esc_html_e( 'Browse Products', 'b2b-sales-kit' ); ?>
				</a>
				
				<div class="product-search">
					<input type="text" id="product-search" placeholder="<?php esc_attr_e( 'Search for products...', 'b2b-sales-kit' ); ?>">
					<button type="button" id="search-products" class="button">
						<?php esc_html_e( 'Search', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</div>
			
			<div id="selected-products" class="selected-products" style="display: none;">
				<h3><?php esc_html_e( 'Selected Products', 'b2b-sales-kit' ); ?></h3>
				<div class="selected-products-list"></div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render the quote form.
	 *
	 * @return string HTML for the quote form.
	 */
	private function render_quote_form() {
		$current_user = wp_get_current_user();
		$form_fields = $this->get_form_fields();
		
		ob_start();
		?>
		<section class="quote-form-section">
			<h2><?php esc_html_e( 'Quote Request Details', 'b2b-sales-kit' ); ?></h2>
			
			<form id="b2bsk-smart-quote-form" class="b2bsk-quote-form" method="post">
				<?php foreach ( $form_fields as $field_id => $field ) : ?>
					<div class="form-row field-<?php echo esc_attr( $field_id ); ?>">
						<?php echo $this->render_form_field( $field_id, $field, $current_user ); ?>
					</div>
				<?php endforeach; ?>
				
				<div class="form-row form-actions">
					<button type="submit" class="button alt submit-quote">
						<?php esc_html_e( 'Submit Quote Request', 'b2b-sales-kit' ); ?>
					</button>
				</div>
				
				<div class="b2bsk-quote-response" style="display: none;"></div>
				
				<?php $this->render_hidden_fields(); ?>
			</form>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get form fields configuration.
	 *
	 * @return array Form fields configuration.
	 */
	private function get_form_fields() {
		$require_message = $this->settings['require_message'] ?? 'no';
		
		// Default fields
		$fields = array(
			'name' => array(
				'label'       => __( 'Name', 'b2b-sales-kit' ),
				'type'        => 'text',
				'required'    => true,
				'placeholder' => __( 'Your full name', 'b2b-sales-kit' ),
			),
			'email' => array(
				'label'       => __( 'Email', 'b2b-sales-kit' ),
				'type'        => 'email',
				'required'    => true,
				'placeholder' => __( 'your@email.com', 'b2b-sales-kit' ),
			),
			'company' => array(
				'label'       => __( 'Company', 'b2b-sales-kit' ),
				'type'        => 'text',
				'required'    => false,
				'placeholder' => __( 'Your company name', 'b2b-sales-kit' ),
			),
			'message' => array(
				'label'       => __( 'Requirements', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'required'    => $require_message === 'yes',
				'placeholder' => __( 'Please describe your specific requirements, quantities, deadlines, or any other details...', 'b2b-sales-kit' ),
				'rows'        => 6,
			),
		);
		
		// Add custom fields from quote fields module
		$custom_fields = $this->get_custom_fields();
		if ( ! empty( $custom_fields ) ) {
			$fields = array_merge( $fields, $custom_fields );
		}
		
		return $fields;
	}

	/**
	 * Get custom fields from quote fields module.
	 *
	 * @return array Custom fields configuration.
	 */
	private function get_custom_fields() {
		$custom_fields = array();
		
		// Get quote fields module
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
			if ( $quotes_module && method_exists( $quotes_module, 'get_module' ) ) {
				$quote_fields_module = $quotes_module->get_module( 'quote_fields' );
				if ( $quote_fields_module ) {
					$user_id = get_current_user_id();
					$fields = $quote_fields_module->get_fields_for_user( $user_id );
					
					// Convert custom fields to form fields format
					foreach ( $fields as $field ) {
						$custom_fields[ 'custom_' . $field['id'] ] = array(
							'label'       => $field['label'] ?: $field['title'],
							'type'        => $field['type'],
							'required'    => $field['required'] === 'yes',
							'placeholder' => $field['placeholder'],
							'choices'     => $field['choices'],
							'field_id'    => $field['id'],
						);
					}
				}
			}
		}
		
		return $custom_fields;
	}

	/**
	 * Render a form field.
	 *
	 * @param string   $field_id Field ID.
	 * @param array    $field    Field configuration.
	 * @param WP_User  $user     Current user.
	 * @return string HTML for the field.
	 */
	private function render_form_field( $field_id, $field, $user ) {
		// Check if this is an address field type
		if ( in_array( $field['type'], array( 'address_billing', 'address_shipping', 'address_company' ) ) ) {
			return $this->render_address_field( $field_id, $field, $user );
		}
		
		// Handle select and checkbox fields
		if ( in_array( $field['type'], array( 'select', 'checkboxes' ) ) ) {
			return $this->render_choice_field( $field_id, $field, $user );
		}
		
		$value = '';
		
		// Pre-populate with user data
		switch ( $field_id ) {
			case 'name':
				$value = $user->display_name;
				break;
			case 'email':
				$value = $user->user_email;
				break;
			case 'company':
				$value = get_user_meta( $user->ID, 'billing_company', true );
				break;
		}
		
		ob_start();
		?>
		<label for="quote_<?php echo esc_attr( $field_id ); ?>">
			<?php echo esc_html( $field['label'] ); ?>
			<?php if ( $field['required'] ) : ?>
				<span class="required">*</span>
			<?php endif; ?>
		</label>
		
		<?php if ( $field['type'] === 'textarea' ) : ?>
			<textarea 
				name="<?php echo esc_attr( $field_id ); ?>" 
				id="quote_<?php echo esc_attr( $field_id ); ?>"
				rows="<?php echo esc_attr( $field['rows'] ?? 4 ); ?>"
				placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>"
				<?php echo $field['required'] ? 'required' : ''; ?>
			><?php echo esc_textarea( $value ); ?></textarea>
		<?php else : ?>
			<input 
				type="<?php echo esc_attr( $field['type'] ); ?>" 
				name="<?php echo esc_attr( $field_id ); ?>" 
				id="quote_<?php echo esc_attr( $field_id ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				placeholder="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>"
				<?php echo $field['required'] ? 'required' : ''; ?>
			>
		<?php endif; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render address fields in quote form.
	 *
	 * @param string  $field_id Field ID.
	 * @param array   $field    Field configuration.
	 * @param WP_User $user     Current user.
	 * @return string HTML for the address field.
	 */
	private function render_address_field( $field_id, $field, $user ) {
		$address_type = str_replace( 'address_', '', $field['type'] );
		
		// Get quote fields module
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
			if ( $quotes_module && method_exists( $quotes_module, 'get_module' ) ) {
				$quote_fields_module = $quotes_module->get_module( 'quote_fields' );
				if ( $quote_fields_module ) {
					$address_fields = $quote_fields_module->get_wc_address_fields( $address_type );
					$user_address = $quote_fields_module->get_user_address_prefill( $user->ID, $address_type );
					
					ob_start();
					?>
					<div class="b2bsk-address-section" data-address-type="<?php echo esc_attr( $address_type ); ?>">
						<h4><?php echo esc_html( $field['label'] ); ?></h4>
						
						<?php foreach ( $address_fields as $field_key => $field_args ) : ?>
							<?php
							$field_name = 'address_' . $address_type . '_' . str_replace( $address_type . '_', '', $field_key );
							$field_value = isset( $user_address[ str_replace( $address_type . '_', '', $field_key ) ] ) 
								? $user_address[ str_replace( $address_type . '_', '', $field_key ) ] 
								: '';
							
							// Customize field args for quote context
							$field_args['custom_attributes'] = array(
								'data-address-type' => $address_type,
								'data-field-component' => str_replace( $address_type . '_', '', $field_key )
							);
							
							if ( function_exists( 'woocommerce_form_field' ) ) {
								woocommerce_form_field( $field_name, $field_args, $field_value );
							}
							?>
						<?php endforeach; ?>
					</div>
					<?php
					return ob_get_clean();
				}
			}
		}
		
		// Fallback if WooCommerce or modules not available
		return '<p>' . __( 'Address fields not available.', 'b2b-sales-kit' ) . '</p>';
	}

	/**
	 * Render choice fields (select, checkboxes).
	 *
	 * @param string  $field_id Field ID.
	 * @param array   $field    Field configuration.
	 * @param WP_User $user     Current user.
	 * @return string HTML for the choice field.
	 */
	private function render_choice_field( $field_id, $field, $user ) {
		$choices = explode( "\n", $field['choices'] );
		$choices = array_map( 'trim', $choices );
		$choices = array_filter( $choices );
		
		ob_start();
		?>
		<label for="quote_<?php echo esc_attr( $field_id ); ?>">
			<?php echo esc_html( $field['label'] ); ?>
			<?php if ( $field['required'] ) : ?>
				<span class="required">*</span>
			<?php endif; ?>
		</label>
		
		<?php if ( $field['type'] === 'select' ) : ?>
			<select 
				name="<?php echo esc_attr( $field_id ); ?>" 
				id="quote_<?php echo esc_attr( $field_id ); ?>"
				<?php echo $field['required'] ? 'required' : ''; ?>
			>
				<option value=""><?php echo esc_html( $field['placeholder'] ?: __( 'Select an option', 'b2b-sales-kit' ) ); ?></option>
				<?php foreach ( $choices as $choice ) : ?>
					<option value="<?php echo esc_attr( $choice ); ?>"><?php echo esc_html( $choice ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php elseif ( $field['type'] === 'checkboxes' ) : ?>
			<div class="checkbox-group">
				<?php foreach ( $choices as $choice ) : ?>
					<label>
						<input 
							type="checkbox" 
							name="<?php echo esc_attr( $field_id ); ?>[]" 
							value="<?php echo esc_attr( $choice ); ?>"
						>
						<?php echo esc_html( $choice ); ?>
					</label>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render hidden fields for the form.
	 */
	private function render_hidden_fields() {
		?>
		<input type="hidden" name="quote_context" value="<?php echo esc_attr( $this->context ); ?>">
		<input type="hidden" name="quote_items" value="<?php echo esc_attr( wp_json_encode( $this->items ) ); ?>">
		<input type="hidden" name="action" value="b2bsk_smart_quote_submission">
		<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'b2bsk_smart_quote' ) ); ?>">
		<?php
	}

	/**
	 * Enqueue assets for the quote page.
	 */
	public function enqueue_quote_page_assets() {
		if ( ! get_query_var( 'b2bsk_quote_page' ) ) {
			return;
		}

		// Enqueue existing quote CSS
		wp_enqueue_style(
			'b2bsk-quotes-frontend',
			plugin_dir_url( __FILE__ ) . 'assets/quotes-frontend.css',
			array(),
			'1.0.0'
		);

		// Enqueue smart quote page specific styles
		wp_add_inline_style( 'b2bsk-quotes-frontend', $this->get_smart_page_css() );

		// Enqueue WooCommerce country-state scripts if WooCommerce is active
		if ( function_exists( 'WC' ) ) {
			wp_enqueue_script( 'wc-country-select' );
			wp_enqueue_script( 'wc-address-i18n' );
			
			// Enqueue select2 for better dropdown experience
			if ( apply_filters( 'woocommerce_checkout_use_select2', true ) ) {
				wp_enqueue_script( 'selectWoo' );
				wp_enqueue_style( 'select2' );
			}
		}

		// Enqueue JavaScript
		wp_enqueue_script(
			'b2bsk-smart-quotes',
			plugin_dir_url( __FILE__ ) . 'assets/smart-quotes.js',
			array( 'jquery', 'wc-country-select', 'wc-address-i18n' ),
			'1.0.0',
			true
		);

		// Localize script with WooCommerce data
		$localize_data = array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'b2bsk_quotes_search_products' ),
			'strings'  => array(
				'loading'        => __( 'Submitting...', 'b2b-sales-kit' ),
				'success'        => __( 'Quote request submitted successfully!', 'b2b-sales-kit' ),
				'error'          => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				'required_field' => __( 'This field is required.', 'b2b-sales-kit' ),
			),
		);
		
		// Add WooCommerce country/state data if available
		if ( function_exists( 'WC' ) ) {
			$localize_data['countries'] = WC()->countries->get_countries();
			$localize_data['states'] = WC()->countries->get_states();
			$localize_data['locale'] = WC()->countries->get_country_locale();
		}
		
		wp_localize_script( 'b2bsk-smart-quotes', 'b2bsk_smart_quotes', $localize_data );
	}

	/**
	 * Get CSS for smart quote page.
	 *
	 * @return string CSS styles.
	 */
	private function get_smart_page_css() {
		return '
		/* Base container styling */
		.b2bsk-quote-container {
			max-width: 800px;
			margin: 0 auto;
			padding: 20px;
		}
		
		.b2bsk-smart-quote-page {
			font-family: inherit;
			line-height: 1.6;
		}
		
		/* Header section */
		.quote-page-header {
			margin-bottom: 30px;
			text-align: center;
			padding: 20px 0;
			border-bottom: 1px solid #e1e5e9;
		}
		
		.quote-page-header h1 {
			margin: 0 0 10px 0;
			font-size: 1.8em;
			font-weight: 600;
			color: #333;
		}
		
		.quote-page-header p {
			margin: 0;
			font-size: 1em;
			color: #666;
		}
		
		/* Items section */
		.quote-items-section {
			margin-bottom: 40px;
		}
		
		.quote-items-section h2 {
			color: #333;
			font-size: 1.5em;
			margin-bottom: 20px;
			padding-bottom: 10px;
			border-bottom: 2px solid #eee;
		}
		
		.quote-items-list {
			display: grid;
			gap: 15px;
		}
		
		.quote-item {
			border: 1px solid #e1e5e9;
			border-radius: 8px;
			padding: 20px;
			background: white;
			box-shadow: 0 2px 8px rgba(0,0,0,0.05);
			transition: box-shadow 0.3s ease;
		}
		
		.quote-item:hover {
			box-shadow: 0 4px 15px rgba(0,0,0,0.1);
		}
		
		.item-details {
			display: flex;
			align-items: flex-start;
			gap: 20px;
		}
		
		.item-image {
			flex-shrink: 0;
		}
		
		.item-image img {
			max-width: 100px;
			height: auto;
			border-radius: 5px;
			border: 1px solid #eee;
		}
		
		.item-info {
			flex: 1;
		}
		
		.item-name {
			margin: 0 0 12px 0;
			font-size: 1.2em;
			font-weight: 600;
			color: #333;
		}
		
		.item-variations {
			margin-bottom: 12px;
		}
		
		.variation-detail {
			display: inline-block;
			margin: 0 15px 5px 0;
			padding: 4px 8px;
			background: #f8f9fa;
			border-radius: 4px;
			font-size: 0.9em;
			color: #666;
		}
		
		.item-meta {
			display: flex;
			gap: 20px;
			flex-wrap: wrap;
		}
		
		.item-meta span {
			padding: 6px 12px;
			background: #e9ecef;
			border-radius: 5px;
			font-size: 0.9em;
			font-weight: 500;
			color: #495057;
		}
		
		/* Form section */
		.quote-form-section {
			background: #fafbfc;
			padding: 30px;
			border-radius: 6px;
			border: 1px solid #e1e5e9;
		}
		
		.quote-form-section h2 {
			margin-top: 0;
			margin-bottom: 25px;
			color: #333;
			font-size: 1.4em;
			font-weight: 600;
		}
		
		.form-row {
			margin-bottom: 25px;
		}
		
		.form-row label {
			display: block;
			margin-bottom: 8px;
			font-weight: 600;
			color: #333;
			font-size: 1.05em;
		}
		
		.form-row input,
		.form-row textarea {
			width: 100%;
			padding: 14px 16px;
			border: 2px solid #e9ecef;
			border-radius: 6px;
			font-size: 1em;
			transition: border-color 0.3s ease, box-shadow 0.3s ease;
			box-sizing: border-box;
		}
		
		.form-row input:focus,
		.form-row textarea:focus {
			outline: none;
			border-color: #667eea;
			box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
		}
		
		.form-row textarea {
			resize: vertical;
			min-height: 120px;
		}
		
		.required {
			color: #dc3545;
			font-weight: bold;
		}
		
		/* Button styling */
		.form-actions {
			margin-top: 25px;
		}
		
		.submit-quote {
			background: #0073aa;
			color: white;
			padding: 12px 24px;
			border: none;
			border-radius: 4px;
			cursor: pointer;
			font-size: 1em;
			font-weight: 500;
			transition: background-color 0.2s ease;
			width: 100%;
		}
		
		.submit-quote:hover {
			background: #005a87;
		}
		
		.submit-quote:disabled {
			opacity: 0.6;
			cursor: not-allowed;
		}
		
		/* Response messages */
		.b2bsk-quote-response {
			margin-top: 20px;
			padding: 15px 20px;
			border-radius: 6px;
			font-weight: 500;
		}
		
		.b2bsk-quote-response.success {
			background: #d1edff;
			color: #0c5460;
			border: 1px solid #b8daff;
		}
		
		.b2bsk-quote-response.error {
			background: #f8d7da;
			color: #721c24;
			border: 1px solid #f5c6cb;
		}
		
		/* Product selection section */
		.quote-product-selection {
			margin-bottom: 30px;
			padding: 20px;
			background: #f8f9fa;
			border-radius: 4px;
			border: 1px solid #e1e5e9;
		}
		
		.quote-product-selection h2 {
			margin-top: 0;
			color: #333;
			font-size: 1.2em;
		}
		
		.product-selection-actions {
			display: flex;
			gap: 15px;
			align-items: center;
			flex-wrap: wrap;
			margin-top: 15px;
		}
		
		.browse-products {
			background: #0073aa;
			color: white;
			padding: 8px 16px;
			text-decoration: none;
			border-radius: 4px;
			font-size: 0.9em;
			transition: background-color 0.2s ease;
		}
		
		.browse-products:hover {
			background: #005a87;
			color: white;
		}
		
		.product-search {
			display: flex;
			gap: 8px;
			align-items: center;
		}
		
		.product-search input {
			padding: 8px 12px;
			border: 1px solid #ddd;
			border-radius: 4px;
			width: 200px;
			font-size: 0.9em;
		}
		
		/* Responsive design */
		@media (max-width: 768px) {
			.b2bsk-quote-container {
				padding: 15px;
			}
			
			.quote-page-header {
				padding: 15px 0;
			}
			
			.quote-page-header h1 {
				font-size: 1.5em;
			}
			
			.quote-form-section {
				padding: 20px;
			}
			
			.item-details {
				flex-direction: column;
				gap: 15px;
			}
			
			.item-image {
				align-self: center;
			}
			
			.item-meta {
				justify-content: center;
			}
			
			.product-selection-actions {
				flex-direction: column;
				align-items: stretch;
			}
			
			.product-search {
				flex-direction: column;
				gap: 10px;
			}
			
			.product-search input {
				width: 100%;
			}
		}
		
		/* Loading state */
		.submit-quote.loading {
			position: relative;
			color: transparent;
		}
		
		.submit-quote.loading:after {
			content: "";
			position: absolute;
			top: 50%;
			left: 50%;
			width: 20px;
			height: 20px;
			margin: -10px 0 0 -10px;
			border: 2px solid transparent;
			border-top: 2px solid white;
			border-radius: 50%;
			animation: spin 1s linear infinite;
		}
		
		@keyframes spin {
			0% { transform: rotate(0deg); }
			100% { transform: rotate(360deg); }
		}
		';
	}

	/**
	 * Get the current context.
	 *
	 * @return string Current context.
	 */
	public function get_context() {
		return $this->context;
	}

	/**
	 * Get the current items.
	 *
	 * @return array Current items.
	 */
	public function get_items() {
		return $this->items;
	}

	/**
	 * Activate rewrite rules.
	 */
	public function activate_rewrite_rules() {
		$this->setup_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Deactivate rewrite rules.
	 */
	public function deactivate_rewrite_rules() {
		flush_rewrite_rules();
	}

	/**
	 * Maybe flush rewrite rules if our rule is missing.
	 */
	public function maybe_flush_rewrite_rules() {
		// Check if our rewrite rule exists
		global $wp_rewrite;
		$rules = get_option( 'rewrite_rules' );
		
		// Debug current rules
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit Rewrite Rules Debug: ' . print_r( array(
				'rules_exist' => $rules ? 'yes' : 'no',
				'our_rule_exists' => ( $rules && isset( $rules['^request-quote/?$'] ) ) ? 'yes' : 'no',
				'total_rules' => $rules ? count( $rules ) : 0
			), true ) );
		}
		
		if ( ! $rules || ! isset( $rules['^request-quote/?$'] ) ) {
			// Rule is missing, add it and flush
			$this->setup_rewrite_rules();
			flush_rewrite_rules();
			
			// Debug log
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'B2B Sales Kit: Flushed rewrite rules for quote page' );
			}
		}
	}
}
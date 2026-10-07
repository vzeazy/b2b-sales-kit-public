<?php
/**
 * Template Helper Functions
 *
 * Provides reusable template components for consistent UI patterns
 * across all B2B dashboard tabs.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Core
 * @since 1.0.0
 */

namespace B2BSalesKit\Core;

/**
 * Template helper class.
 */
class B2BSK_Template_Helpers {

	/**
	 * Render an empty state component.
	 *
	 * @param array $args {
	 *     Optional. Arguments for the empty state component.
	 *
	 *     @type string $icon       Icon identifier (dashicon name or 'svg' for custom). Default 'list-view'.
	 *     @type string $svg        Custom SVG markup if icon is 'svg'. Default empty.
	 *     @type string $title      Title text. Default 'No items found'.
	 *     @type string $text       Description text. Default empty.
	 *     @type string $action     HTML for action button(s). Default empty.
	 *     @type string $class      Additional CSS classes. Default empty.
	 * }
	 */
	public static function render_empty_state( $args = array() ) {
		$defaults = array(
			'icon'   => 'list-view',
			'svg'    => '',
			'title'  => __( 'No items found', 'b2b-sales-kit' ),
			'text'   => '',
			'action' => '',
			'class'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$classes = 'b2bsk-empty-state';
		if ( ! empty( $args['class'] ) ) {
			$classes .= ' ' . esc_attr( $args['class'] );
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<div class="b2bsk-empty-state__icon">
				<?php if ( 'svg' === $args['icon'] && ! empty( $args['svg'] ) ) : ?>
					<?php echo wp_kses( $args['svg'], self::allowed_svg_tags() ); ?>
				<?php else : ?>
					<span class="dashicons dashicons-<?php echo esc_attr( $args['icon'] ); ?>"></span>
				<?php endif; ?>
			</div>
			<h3 class="b2bsk-empty-state__title"><?php echo esc_html( $args['title'] ); ?></h3>
			<?php if ( ! empty( $args['text'] ) ) : ?>
				<p class="b2bsk-empty-state__text"><?php echo esc_html( $args['text'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $args['action'] ) ) : ?>
				<div class="b2bsk-empty-state__action">
					<?php echo wp_kses_post( $args['action'] ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a loading overlay component.
	 *
	 * @param array $args {
	 *     Optional. Arguments for the loading overlay.
	 *
	 *     @type string $id         ID attribute. Default 'b2bsk-loading-overlay'.
	 *     @type string $text       Loading text. Default 'Loading...'.
	 *     @type bool   $active     Whether overlay is initially active. Default false.
	 *     @type string $class      Additional CSS classes. Default empty.
	 * }
	 */
	public static function render_loading_overlay( $args = array() ) {
		$defaults = array(
			'id'     => 'b2bsk-loading-overlay',
			'text'   => __( 'Loading...', 'b2b-sales-kit' ),
			'active' => false,
			'class'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$classes = 'b2bsk-loading-overlay';
		if ( $args['active'] ) {
			$classes .= ' active';
		}
		if ( ! empty( $args['class'] ) ) {
			$classes .= ' ' . esc_attr( $args['class'] );
		}
		?>
		<div id="<?php echo esc_attr( $args['id'] ); ?>" class="<?php echo esc_attr( $classes ); ?>">
			<div class="b2bsk-loading-content">
				<div class="b2bsk-loading-spinner"></div>
				<div class="b2bsk-loading-text"><?php echo esc_html( $args['text'] ); ?></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render an inline loading indicator.
	 *
	 * @param string $text Loading text. Default 'Loading...'.
	 * @param string $class Additional CSS classes. Default empty.
	 */
	public static function render_loading_inline( $text = '', $class = '' ) {
		if ( empty( $text ) ) {
			$text = __( 'Loading...', 'b2b-sales-kit' );
		}

		$classes = 'b2bsk-loading-inline';
		if ( ! empty( $class ) ) {
			$classes .= ' ' . esc_attr( $class );
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<span class="b2bsk-spinner"></span>
			<span><?php echo esc_html( $text ); ?></span>
		</div>
		<?php
	}

	/**
	 * Render a card component.
	 *
	 * @param array $args {
	 *     Arguments for the card component.
	 *
	 *     @type string $title      Card title. Required.
	 *     @type string $subtitle   Card subtitle. Default empty.
	 *     @type string $content    Card body content. Required.
	 *     @type string $footer     Card footer content. Default empty.
	 *     @type string $class      Additional CSS classes. Default empty.
	 *     @type bool   $elevated   Use elevated style. Default false.
	 *     @type bool   $clickable  Make card clickable. Default false.
	 * }
	 */
	public static function render_card( $args ) {
		$defaults = array(
			'title'     => '',
			'subtitle'  => '',
			'content'   => '',
			'footer'    => '',
			'class'     => '',
			'elevated'  => false,
			'clickable' => false,
		);

		$args = wp_parse_args( $args, $defaults );

		if ( empty( $args['title'] ) || empty( $args['content'] ) ) {
			return;
		}

		$classes = 'b2bsk-card';
		if ( $args['elevated'] ) {
			$classes .= ' b2bsk-card--elevated';
		}
		if ( $args['clickable'] ) {
			$classes .= ' b2bsk-card--clickable';
		}
		if ( ! empty( $args['class'] ) ) {
			$classes .= ' ' . esc_attr( $args['class'] );
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<h3 class="b2bsk-card__title"><?php echo esc_html( $args['title'] ); ?></h3>
			<?php if ( ! empty( $args['subtitle'] ) ) : ?>
				<p class="b2bsk-card__subtitle"><?php echo esc_html( $args['subtitle'] ); ?></p>
			<?php endif; ?>
			<div class="b2bsk-card__body">
				<?php echo wp_kses_post( $args['content'] ); ?>
			</div>
			<?php if ( ! empty( $args['footer'] ) ) : ?>
				<div class="b2bsk-card__footer">
					<?php echo wp_kses_post( $args['footer'] ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a button.
	 *
	 * @param array $args {
	 *     Arguments for the button.
	 *
	 *     @type string $text       Button text. Required.
	 *     @type string $url        Button URL (for link buttons). Default '#'.
	 *     @type string $type       Button type: 'button', 'submit', 'link'. Default 'button'.
	 *     @type string $variant    Button variant: 'primary', 'secondary', 'success', 'danger', 'ghost'. Default 'primary'.
	 *     @type string $size       Button size: 'small', 'default', 'large'. Default 'default'.
	 *     @type bool   $full       Full width button. Default false.
	 *     @type bool   $loading    Show loading state. Default false.
	 *     @type bool   $disabled   Disabled state. Default false.
	 *     @type string $icon       Dashicon name. Default empty.
	 *     @type string $custom_icon Custom SVG markup. Default empty.
	 *     @type bool   $icon_only  Icon-only button. Default false.
	 *     @type string $class      Additional CSS classes. Default empty.
	 *     @type array  $attributes Additional HTML attributes. Default empty.
	 * }
	 * @return string Button HTML.
	 */
	public static function get_button( $args ) {
		$defaults = array(
			'text'        => '',
			'url'         => '#',
			'type'        => 'button',
			'variant'     => 'primary',
			'size'        => 'default',
			'full'        => false,
			'loading'     => false,
			'disabled'    => false,
			'icon'        => '',
			'custom_icon' => '',
			'icon_only'   => false,
			'class'       => '',
			'attributes'  => array(),
		);

		$args = wp_parse_args( $args, $defaults );

		if ( empty( $args['text'] ) && ! $args['icon_only'] ) {
			return '';
		}

		// Build classes
		$classes = array( 'b2bsk-btn' );
		$classes[] = 'b2bsk-btn--' . esc_attr( $args['variant'] );
		
		if ( 'small' === $args['size'] || 'large' === $args['size'] ) {
			$classes[] = 'b2bsk-btn--' . esc_attr( $args['size'] );
		}
		
		if ( $args['full'] ) {
			$classes[] = 'b2bsk-btn--full';
		}
		
		if ( $args['loading'] ) {
			$classes[] = 'b2bsk-btn--loading';
		}
		
		if ( $args['icon_only'] ) {
			$classes[] = 'b2bsk-btn--icon-only';
		}
		
		if ( ! empty( $args['class'] ) ) {
			$classes[] = esc_attr( $args['class'] );
		}

		// Build attributes
		$attributes = array(
			'class' => implode( ' ', $classes ),
		);

		if ( 'link' === $args['type'] ) {
			$attributes['href'] = esc_url( $args['url'] );
		} else {
			$attributes['type'] = esc_attr( $args['type'] );
		}

		if ( $args['disabled'] ) {
			$attributes['disabled'] = 'disabled';
		}

		// Merge custom attributes
		$attributes = array_merge( $attributes, $args['attributes'] );

		// Build attribute string
		$attr_string = '';
		foreach ( $attributes as $attr => $value ) {
			$attr_string .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $value ) . '"';
		}

		// Build button content
		$content = '';
		if ( ! empty( $args['custom_icon'] ) ) {
			$content .= wp_kses( $args['custom_icon'], self::allowed_svg_tags() );
		} elseif ( ! empty( $args['icon'] ) ) {
			$content .= '<span class="dashicons dashicons-' . esc_attr( $args['icon'] ) . '"></span>';
		}
		if ( ! $args['icon_only'] ) {
			$content .= '<span>' . esc_html( $args['text'] ) . '</span>';
		}

		// Return button HTML
		$tag = 'link' === $args['type'] ? 'a' : 'button';
		return sprintf(
			'<%1$s%2$s>%3$s</%1$s>',
			$tag,
			$attr_string,
			$content
		);
	}

	/**
	 * Render a button.
	 *
	 * @param array $args Button arguments. See get_button() for details.
	 */
	public static function render_button( $args ) {
		echo self::get_button( $args );
	}

	/**
	 * Render an add to cart button with consistent icon.
	 *
	 * @param array $args Button arguments. See get_button() for details.
	 */
	public static function render_add_to_cart_button( $args = array() ) {
		$defaults = array(
			'text'        => __( 'Add to Cart', 'b2b-sales-kit' ),
			'variant'     => 'primary',
			'custom_icon' => self::get_cart_plus_icon(),
		);
		$args = wp_parse_args( $args, $defaults );
		
		// Replace icon with custom_icon for consistent cart-plus icon
		if ( isset( $args['custom_icon'] ) ) {
			$args['icon'] = 'custom';
		}
		
		return self::get_button( $args );
	}

	/**
	 * Get standardized cart plus icon.
	 *
	 * @return string SVG markup for cart-plus icon.
	 */
	public static function get_cart_plus_icon() {
		return '<svg class="b2bsk-icon b2bsk-icon--cart-plus" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
			<circle cx="9" cy="21" r="1"/>
			<circle cx="20" cy="21" r="1"/>
			<path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
			<line x1="12" y1="8" x2="12" y2="14"/>
			<line x1="9" y1="11" x2="15" y2="11"/>
		</svg>';
	}

	/**
	 * Get standardized trash/remove icon.
	 *
	 * @return string SVG markup for trash icon.
	 */
	public static function get_trash_icon() {
		return '<svg class="b2bsk-icon b2bsk-icon--trash" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
			<polyline points="3,6 5,6 21,6"/>
			<path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
			<line x1="10" y1="11" x2="10" y2="17"/>
			<line x1="14" y1="11" x2="14" y2="17"/>
		</svg>';
	}

	/**
	 * Get allowed SVG tags for wp_kses.
	 *
	 * @return array Allowed SVG tags and attributes.
	 */
	private static function allowed_svg_tags() {
		return array(
			'svg'      => array(
				'class'           => true,
				'aria-hidden'     => true,
				'aria-labelledby' => true,
				'role'            => true,
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
			),
			'g'        => array( 'fill' => true ),
			'title'    => array( 'title' => true ),
			'path'     => array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'circle'   => array(
				'cx'     => true,
				'cy'     => true,
				'r'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'fill'   => true,
				'stroke' => true,
				'rx'     => true,
				'ry'     => true,
			),
			'line'     => array(
				'x1'     => true,
				'y1'     => true,
				'x2'     => true,
				'y2'     => true,
				'stroke' => true,
				'stroke-width' => true,
			),
			'polyline' => array(
				'points' => true,
				'fill'   => true,
				'stroke' => true,
				'stroke-width' => true,
			),
		);
	}
}
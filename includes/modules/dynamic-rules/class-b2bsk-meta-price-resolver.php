<?php
/**
 * Meta Price Resolver
 *
 * Resolves product prices from configurable product meta structures.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules
 */

namespace B2BSalesKit\Modules\DynamicRules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve prices from store-defined product meta.
 */
class B2BSK_Meta_Price_Resolver {

	/**
	 * Resolve a price from configured meta sources.
	 *
	 * @param array $context Context array.
	 * @param array $config  Resolver configuration.
	 * @return array{found:bool,price:float|null,source_code:string,source_detail:string}
	 */
	public function resolve_price( $context, $config ) {
		$raw_result = $this->resolve_raw_price( $context, $config );
		return apply_filters( 'b2bsk_meta_price_resolver_result', $raw_result, $context, $config );
	}

	/**
	 * Resolve native/template meta without extension filters.
	 *
	 * This is intentionally separate so cache providers can store only native
	 * metadata and every request still executes the contextual result filter.
	 *
	 * @param array $context Context array.
	 * @param array $config Resolver configuration.
	 * @return array Raw result.
	 */
	public function resolve_raw_price( $context, $config ) {
		$context = wp_parse_args(
			$context,
			array(
				'product_id' => 0,
				'user_id'    => 0,
				'group_id'   => 0,
			)
		);

		$config = wp_parse_args(
			$config,
			array(
				'type'         => 'native',
				'source_key'   => '',
				'path_lines'   => array(),
				'allow_parent' => true,
			)
		);

		$result = array(
			'found'        => false,
			'price'        => null,
			'source_code'  => '',
			'source_detail'=> '',
		);

		switch ( $config['type'] ) {
			case 'template_meta':
				$result = $this->resolve_template_meta_price( $context, $config );
				break;
			case 'json_meta':
				$result = $this->resolve_json_meta_price( $context, $config );
				break;
			case 'native':
			default:
				$result = $this->resolve_native_meta_price( $context, $config );
				break;
		}

		return $result;
	}

	/**
	 * Resolve price from native B2B Sales Kit meta keys.
	 *
	 * @param array $context Context.
	 * @param array $config  Config.
	 * @return array
	 */
	private function resolve_native_meta_price( $context, $config ) {
		$product_ids = $this->get_candidate_product_ids( (int) $context['product_id'], ! empty( $config['allow_parent'] ) );
		$group_id = absint( $context['group_id'] );

		if ( ! $group_id || empty( $product_ids ) ) {
			return $this->not_found();
		}

		foreach ( $product_ids as $product_id ) {
			$is_variation = 'product_variation' === get_post_type( $product_id );
			$prefix = $is_variation ? '_b2bsk_variation_group_price_' : '_b2bsk_group_price_';

			$sale_key = $prefix . 'sale_' . $group_id;
			$sale_price = get_post_meta( $product_id, $sale_key, true );
			
			// Fallback to generic key if variation key not found
			if ( $is_variation && ! $this->is_valid_price( $sale_price ) ) {
				$generic_sale_key = '_b2bsk_group_price_sale_' . $group_id;
				$sale_price = get_post_meta( $product_id, $generic_sale_key, true );
				if ( $this->is_valid_price( $sale_price ) ) {
					$sale_key = $generic_sale_key;
				}
			}

			if ( $this->is_valid_price( $sale_price ) ) {
				return $this->found( (float) $sale_price, 'native_sale', $sale_key );
			}

			$regular_key = $prefix . 'regular_' . $group_id;
			$regular_price = get_post_meta( $product_id, $regular_key, true );

			// Fallback to generic key if variation key not found
			if ( $is_variation && ! $this->is_valid_price( $regular_price ) ) {
				$generic_regular_key = '_b2bsk_group_price_regular_' . $group_id;
				$regular_price = get_post_meta( $product_id, $generic_regular_key, true );
				if ( $this->is_valid_price( $regular_price ) ) {
					$regular_key = $generic_regular_key;
				}
			}

			if ( $this->is_valid_price( $regular_price ) ) {
				return $this->found( (float) $regular_price, 'native_regular', $regular_key );
			}

			$legacy_key = '_b2bsk_custom_pricing_' . $group_id;
			$legacy_price = get_post_meta( $product_id, $legacy_key, true );
			if ( $this->is_valid_price( $legacy_price ) ) {
				return $this->found( (float) $legacy_price, 'native_legacy', $legacy_key );
			}
		}

		return $this->not_found();
	}

	/**
	 * Resolve price from template-based meta keys.
	 *
	 * @param array $context Context.
	 * @param array $config  Config.
	 * @return array
	 */
	private function resolve_template_meta_price( $context, $config ) {
		$product_ids = $this->get_candidate_product_ids( (int) $context['product_id'], ! empty( $config['allow_parent'] ) );
		if ( empty( $product_ids ) ) {
			return $this->not_found();
		}

		$key_templates = array();
		if ( ! empty( $config['source_key'] ) ) {
			$key_templates[] = $config['source_key'];
		}
		if ( ! empty( $config['path_lines'] ) && is_array( $config['path_lines'] ) ) {
			$key_templates = array_merge( $key_templates, $config['path_lines'] );
		}
		$key_templates = array_values( array_filter( array_map( 'trim', $key_templates ) ) );

		if ( empty( $key_templates ) ) {
			return $this->not_found();
		}

		foreach ( $product_ids as $product_id ) {
			foreach ( $key_templates as $template ) {
				$meta_key = $this->apply_context_tokens( $template, $context, $product_id );
				if ( '' === $meta_key ) {
					continue;
				}

				$value = get_post_meta( $product_id, $meta_key, true );
				if ( $this->is_valid_price( $value ) ) {
					return $this->found( (float) $value, 'template_meta', $meta_key );
				}
			}
		}

		return $this->not_found();
	}

	/**
	 * Resolve price from JSON meta field paths.
	 *
	 * @param array $context Context.
	 * @param array $config  Config.
	 * @return array
	 */
	private function resolve_json_meta_price( $context, $config ) {
		$product_ids = $this->get_candidate_product_ids( (int) $context['product_id'], ! empty( $config['allow_parent'] ) );
		if ( empty( $product_ids ) || empty( $config['source_key'] ) ) {
			return $this->not_found();
		}

		$path_templates = array_values(
			array_filter(
				array_map(
					'trim',
					! empty( $config['path_lines'] ) && is_array( $config['path_lines'] )
						? $config['path_lines']
						: array(
							'groups.{group_id}.price',
							'groups.{group_slug}.price',
							'groups.{group_id}.sale_price',
						)
				)
			)
		);

		foreach ( $product_ids as $product_id ) {
			$raw = get_post_meta( $product_id, $config['source_key'], true );
			if ( '' === $raw || null === $raw ) {
				continue;
			}

			$data = json_decode( (string) $raw, true );
			if ( ! is_array( $data ) ) {
				continue;
			}

			foreach ( $path_templates as $path_template ) {
				$path = $this->apply_context_tokens( $path_template, $context, $product_id );
				$value = $this->get_nested_value( $data, $path );
				if ( $this->is_valid_price( $value ) ) {
					$detail = $config['source_key'] . ':' . $path;
					return $this->found( (float) $value, 'json_meta', $detail );
				}
			}
		}

		return $this->not_found();
	}

	/**
	 * Build candidate product IDs (variation first, then parent).
	 *
	 * @param int  $product_id    Product ID.
	 * @param bool $allow_parent  Whether to include parent product.
	 * @return int[]
	 */
	private function get_candidate_product_ids( $product_id, $allow_parent ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return array();
		}

		$ids = array( $product_id );

		if ( $allow_parent ) {
			$product = wc_get_product( $product_id );
			if ( $product && method_exists( $product, 'get_parent_id' ) ) {
				$parent_id = absint( $product->get_parent_id() );
				if ( $parent_id && $parent_id !== $product_id ) {
					$ids[] = $parent_id;
				}
			}
		}

		return array_values( array_unique( array_map( 'absint', $ids ) ) );
	}

	/**
	 * Replace context tokens in templates.
	 *
	 * @param string $template   Template string.
	 * @param array  $context    Context.
	 * @param int    $product_id Product ID to resolve against.
	 * @return string
	 */
	private function apply_context_tokens( $template, $context, $product_id ) {
		$group_slug = '';
		if ( ! empty( $context['group_id'] ) ) {
			$group_post = get_post( (int) $context['group_id'] );
			if ( $group_post ) {
				$group_slug = (string) $group_post->post_name;
			}
		}

		$replacements = array(
			'{group_id}'   => (string) absint( $context['group_id'] ),
			'{group_slug}' => $group_slug,
			'{user_id}'    => (string) absint( $context['user_id'] ),
			'{product_id}' => (string) absint( $product_id ),
		);

		return strtr( (string) $template, $replacements );
	}

	/**
	 * Get dot-path value from nested array.
	 *
	 * @param array  $data Nested array.
	 * @param string $path Dot path.
	 * @return mixed|null
	 */
	private function get_nested_value( $data, $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return null;
		}

		$parts = explode( '.', $path );
		$current = $data;

		foreach ( $parts as $part ) {
			if ( ! is_array( $current ) || ! array_key_exists( $part, $current ) ) {
				return null;
			}
			$current = $current[ $part ];
		}

		return $current;
	}

	/**
	 * Check whether value is a valid price.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function is_valid_price( $value ) {
		return '' !== $value && null !== $value && is_numeric( $value ) && (float) $value >= 0;
	}

	/**
	 * Build found response payload.
	 *
	 * @param float  $price  Price.
	 * @param string $code   Source code.
	 * @param string $detail Source detail.
	 * @return array
	 */
	private function found( $price, $code, $detail ) {
		return array(
			'found'         => true,
			'price'         => $price,
			'source_code'   => $code,
			'source_detail' => $detail,
		);
	}

	/**
	 * Build not-found payload.
	 *
	 * @return array
	 */
	private function not_found() {
		return array(
			'found'         => false,
			'price'         => null,
			'source_code'   => '',
			'source_detail' => '',
		);
	}
}


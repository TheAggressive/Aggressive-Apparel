<?php
/**
 * Size Option Sorter Class
 *
 * Lists sizes in apparel order (XXS → XS → S → M → L → XL → XXL → 3XL …)
 * instead of alphabetical or database order.
 *
 * @package Aggressive_Apparel
 * @since 1.45.0
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Size Option Sorter Class
 *
 * Orders the size terms WooCommerce reads for a product (the variation chips
 * and the "Additional information" table), and provides the comparison the
 * theme's own size lists use (shop filter, sticky bar).
 *
 * @since 1.45.0
 */
class Size_Option_Sorter {

	/**
	 * Input name values that identify a size attribute.
	 *
	 * @var string[]
	 */
	private const SIZE_INPUT_NAMES = array(
		'attribute_pa_size',
		'attribute_size',
	);

	/**
	 * Multiplier applied to a float rank before casting to a CSS `order` integer.
	 *
	 * Ranks can be fractional (half shoe sizes rank 108.5 vs 109 for size 9), and
	 * `order` only accepts integers. Scaling by 10 keeps one decimal place of
	 * precision so those neighbours don't collapse onto the same value.
	 *
	 * @var int
	 */
	private const CSS_ORDER_SCALE = 10;

	/**
	 * CSS `order` value for a size that has no known rank.
	 *
	 * Large enough to sort after any real size (the highest realistic rank is a
	 * numeric size, 100 + value), small enough to stay a valid integer.
	 *
	 * @var int
	 */
	private const CSS_ORDER_UNKNOWN = 999999;

	/**
	 * Base size ranks for standard apparel sizes.
	 *
	 * @var array<string, int>
	 */
	private const BASE_RANKS = array(
		'XS' => 1,
		'S'  => 2,
		'M'  => 3,
		'L'  => 4,
		'XL' => 5,
	);

	/**
	 * Initialize the size option sorter.
	 *
	 * @return void
	 */
	public function init(): void {
		// Source order, so keyboard and screen reader order match what is seen.
		add_filter( 'woocommerce_get_product_terms', array( $this, 'sort_product_size_terms' ), 10, 4 );
		add_filter( 'woocommerce_attribute', array( $this, 'sort_custom_size_values' ), 10, 3 );
		// Custom (non-taxonomy) sizes reach the chips unsorted.
		// Priority 20: after Color_Block_Swatch_Manager (priority 10).
		add_filter( 'render_block_' . Block_Pill_Helper::BLOCK_NAME, array( $this, 'sort_size_options_in_block' ), 20, 2 );
	}

	/**
	 * Sort a product's size terms.
	 *
	 * Only lists of terms, names or slugs: a list of IDs says nothing about size.
	 *
	 * @param mixed                $terms      Terms, as requested by `fields`.
	 * @param int                  $product_id Product ID.
	 * @param string               $taxonomy   Attribute taxonomy.
	 * @param array<string, mixed> $args       Term query arguments.
	 * @return mixed
	 */
	public function sort_product_size_terms( $terms, $product_id, $taxonomy, $args = array() ) {
		$fields = $args['fields'] ?? 'all';
		if ( ! is_array( $terms ) || ! self::is_size_attribute( (string) $taxonomy ) || ! in_array( $fields, array( 'all', 'names', 'slugs' ), true ) ) {
			return $terms;
		}

		usort(
			$terms,
			static fn( $a, $b ): int => self::compare(
				$a instanceof \WP_Term ? $a->name : (string) $a,
				$b instanceof \WP_Term ? $b->name : (string) $b
			)
		);

		return $terms;
	}

	/**
	 * Sort a custom "Size" attribute in the "Additional information" table,
	 * whose values never pass through the term query above.
	 *
	 * @param mixed $html      Formatted values.
	 * @param mixed $attribute Product attribute.
	 * @param mixed $values    Values, possibly linked.
	 * @return mixed
	 */
	public function sort_custom_size_values( $html, $attribute, $values ) {
		if ( ! $attribute instanceof \WC_Product_Attribute || $attribute->is_taxonomy() || ! is_array( $values )
			|| ! self::is_size_attribute( strtolower( $attribute->get_name() ) ) ) {
			return $html;
		}

		usort(
			$values,
			static fn( $a, $b ): int => self::compare( wp_strip_all_tags( (string) $a ), wp_strip_all_tags( (string) $b ) )
		);

		return wpautop( wptexturize( implode( ', ', $values ) ) );
	}

	/**
	 * Sort size options in WooCommerce variation selector blocks.
	 *
	 * @param string               $block_content The block content.
	 * @param array<string, mixed> $block         The block data.
	 * @return string Modified block content.
	 */
	public function sort_size_options_in_block( string $block_content, array $block ): string {
		if ( ! Block_Pill_Helper::is_attribute_options_block( $block ) ) {
			return $block_content;
		}

		$has_size = false;
		foreach ( self::SIZE_INPUT_NAMES as $name ) {
			if ( strpos( $block_content, $name ) !== false ) {
				$has_size = true;
				break;
			}
		}

		if ( ! $has_size ) {
			return $block_content;
		}

		return $this->sort_labels_by_size( $block_content );
	}

	/**
	 * Reorder label elements by size rank using DOMDocument.
	 *
	 * @param string $block_content The block content to modify.
	 * @return string Modified block content.
	 */
	private function sort_labels_by_size( string $block_content ): string {
		$dom = Block_Pill_Helper::load_dom( $block_content );
		if ( ! $dom ) {
			return $block_content;
		}

		$buttons = Block_Pill_Helper::get_option_buttons( $dom );

		// Apply ordering via CSS `order` rather than moving nodes: the options are
		// rendered through the block's `data-wp-each` directive, which associates
		// each DOM child with its data item positionally — physically reordering
		// the buttons would desync selection. CSS order is purely visual and safe.
		$modified = false;
		foreach ( $buttons as $button ) {
			$size_value = $button->getAttribute( 'value' );
			if ( '' === $size_value ) {
				continue;
			}

			// The block-level check above only proves the *content* mentions a size
			// attribute. When a block carries several attributes, that would also
			// order the colour chips — ranking "black" as unknown. Confirm this
			// specific button belongs to a size attribute before touching it.
			if ( ! self::is_size_option_button( $button ) ) {
				continue;
			}

			$existing_style = $button->getAttribute( 'style' );
			$button->setAttribute(
				'style',
				trim( $existing_style . ';order:' . self::css_order( $size_value ) . ';', '; ' )
			);
			$modified = true;
		}

		if ( ! $modified ) {
			return $block_content;
		}

		return Block_Pill_Helper::save_dom( $dom, $block_content );
	}

	/**
	 * Whether an option chip belongs to a size attribute.
	 *
	 * WooCommerce ids/names each chip as `{attribute_name}-{value}`, so the
	 * button itself records which attribute it came from.
	 *
	 * @param \DOMElement $button The option chip <button> element.
	 * @return bool
	 */
	private static function is_size_option_button( \DOMElement $button ): bool {
		foreach ( array( $button->getAttribute( 'id' ), $button->getAttribute( 'name' ) ) as $identifier ) {
			if ( '' === $identifier ) {
				continue;
			}

			foreach ( self::SIZE_INPUT_NAMES as $size_name ) {
				if ( 0 === strpos( $identifier, $size_name ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * CSS `order` value for a size label.
	 *
	 * `order` accepts integers only. `size_rank()` returns a float — and
	 * PHP_FLOAT_MAX for unknown sizes, which stringifies as
	 * "1.7976931348623E+308" and makes the browser discard the whole
	 * declaration. Map both cases onto safe integers, preserving sort order.
	 *
	 * @param string $size Size label (case-insensitive).
	 * @return int Sort order suitable for the CSS `order` property.
	 */
	private static function css_order( string $size ): int {
		$rank = self::size_rank( $size );

		if ( ! is_finite( $rank ) ) {
			return self::CSS_ORDER_UNKNOWN;
		}

		$scaled = $rank * self::CSS_ORDER_SCALE;

		if ( $scaled >= (float) self::CSS_ORDER_UNKNOWN ) {
			return self::CSS_ORDER_UNKNOWN;
		}

		return (int) round( $scaled );
	}

	/**
	 * Compare two size labels, smallest first. Labels with no known rank compare
	 * equal, so a stable sort keeps them in the order they were given.
	 *
	 * @param string $a Size label.
	 * @param string $b Size label.
	 */
	public static function compare( string $a, string $b ): int {
		return self::size_rank( $a ) <=> self::size_rank( $b );
	}

	/**
	 * Calculate a numeric rank for a size label.
	 *
	 * Mirrors sizeRank() in quick-view/product-data.ts; size-order.json there
	 * holds the order both are tested against.
	 *
	 * Ranking order:
	 * - Multiplied smalls: 3XS or XXXS (-3), 2XS or XXS (-2)
	 * - Base sizes: XS (1), S (2), M (3), L (4), XL (5)
	 * - Multiplied larges: 2XL or XXL (7), 3XL or XXXL (8), … 7XL (12)
	 * - Numeric sizes: 100 + value
	 * - Unknown: PHP_FLOAT_MAX
	 *
	 * @param string $size Size label (case-insensitive).
	 * @return float Sort rank.
	 */
	public static function size_rank( string $size ): float {
		$s = strtoupper( trim( $size ) );

		// XXS, XXL, XXXL … are 2XS, 2XL, 3XL spelled out.
		if ( preg_match( '/^(X{2,})([SL])$/', $s, $matches ) ) {
			$s = strlen( $matches[1] ) . 'X' . $matches[2];
		}

		// Multiplied small: 2XS, 3XS, etc. — smaller means lower rank.
		if ( preg_match( '/^(\d+)XS$/', $s, $matches ) ) {
			return - (float) $matches[1];
		}

		// Base sizes: XS, S, M, L, XL.
		if ( isset( self::BASE_RANKS[ $s ] ) ) {
			return (float) self::BASE_RANKS[ $s ];
		}

		// Multiplied large: 2XL, 3XL, … 7XL.
		if ( preg_match( '/^(\d+)XL$/', $s, $matches ) ) {
			return 5.0 + (float) $matches[1];
		}

		// Numeric sizes (e.g. shoe sizes).
		if ( is_numeric( $s ) ) {
			return 100.0 + (float) $s;
		}

		return PHP_FLOAT_MAX;
	}

	/**
	 * Check if a taxonomy slug is a size attribute.
	 *
	 * @param string $slug Taxonomy slug (e.g. 'pa_size').
	 * @return bool
	 */
	public static function is_size_attribute( string $slug ): bool {
		return in_array( $slug, array( 'pa_size', 'size' ), true );
	}
}

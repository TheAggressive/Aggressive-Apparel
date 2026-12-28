<?php
/**
 * Product Filter Data Provider
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

use Aggressive_Apparel\Core\Cache_Helper;

defined( 'ABSPATH' ) || exit;

/** Loads and caches the taxonomy, attribute, and price data used by filters. */
final class Product_Filter_Data {

	private const CACHE_KEY = 'aa_pf_v3_data';
	private const CACHE_TTL = 900;

	/**
	 * Request-local data.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $data = null;

	/** Return all filter source data. */
	public function get(): array {
		if ( null !== $this->data ) {
			return $this->data;
		}

		$data = Cache_Helper::remember(
			self::CACHE_KEY,
			self::CACHE_TTL,
			fn(): array => array(
				'categories'      => $this->safely( array( $this, 'categories' ) ),
				'colorTerms'      => $this->safely( array( $this, 'colors' ) ),
				'sizeTerms'       => $this->safely( array( $this, 'sizes' ) ),
				'collectionTerms' => $this->safely( array( $this, 'collections' ) ),
				'priceRange'      => $this->safely(
					array( $this, 'price_range' ),
					array(
						'min' => 0,
						'max' => 0,
					)
				),
				'stockStatuses'   => $this->stock_statuses(),
			),
			static fn( $cached ): bool => is_array( $cached ) && isset( $cached['colorTerms'], $cached['collectionTerms'] )
		);

		$this->data = is_array( $data ) ? $data : array();

		return $this->data;
	}

	/** Invalidate persistent and request-local data. */
	public function flush(): void {
		$this->data = null;
		delete_transient( self::CACHE_KEY );
	}

	/** Native managed Sales category URL, including empty archives. */
	public function sales_category_url(): string {
		$term = get_term_by( 'slug', Sale_Category::TERM_SLUG, 'product_cat' );
		if ( ! $term instanceof \WP_Term ) {
			return '';
		}

		$link = get_term_link( $term );
		return is_wp_error( $link ) ? '' : esc_url_raw( $link );
	}

	/**
	 * Execute a data reader without allowing optional catalogue data to crash a page.
	 *
	 * @param array{object, string} $reader   Data reader.
	 * @param array                 $fallback Failure value.
	 * @return array
	 */
	private function safely( array $reader, array $fallback = array() ): array {
		if ( ! is_callable( $reader ) ) {
			return $fallback;
		}

		try {
			return $reader();
		} catch ( \Throwable ) {
			return $fallback;
		}
	}

	/** Product categories with native counts and canonical links. */
	private function categories(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$categories = array();
		foreach ( $terms as $term ) {
			if ( 'uncategorized' === $term->slug ) {
				continue;
			}
			$link         = get_term_link( $term );
			$categories[] = array(
				'id'     => $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'count'  => $term->count,
				'parent' => $term->parent,
				'link'   => is_wp_error( $link ) ? '' : esc_url_raw( $link ),
			);
		}

		return $categories;
	}

	/** Color attribute terms with display values. */
	private function colors(): array {
		$colors = ( new Color_Data_Manager() )->get_color_terms();
		$result = array();
		foreach ( $colors as $color ) {
			$result[] = array(
				'slug'  => $color['slug'],
				'name'  => $color['name'],
				'value' => $color['value'],
				'type'  => $color['type'],
				'count' => $color['count'],
			);
		}
		return $result;
	}

	/**
	 * Size attribute terms, smallest first: the order the product page and the
	 * sticky bar use. Terms nobody dragged into place would otherwise list
	 * alphabetically (2XL before S). Unrecognised sizes keep their term order.
	 */
	private function sizes(): array {
		$sizes = $this->simple_terms( 'pa_size', 'menu_order' );

		usort(
			$sizes,
			static fn( array $a, array $b ): int => Size_Option_Sorter::size_rank( $a['name'] ) <=> Size_Option_Sorter::size_rank( $b['name'] )
		);

		return $sizes;
	}

	/** Collection (audience) attribute terms, in the admin's term order. */
	private function collections(): array {
		return $this->simple_terms( 'pa_collection', 'menu_order' );
	}

	/**
	 * Read simple attribute terms.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $orderby  Term ordering.
	 */
	private function simple_terms( string $taxonomy, string $orderby ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => $orderby,
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		return array_map(
			static fn( \WP_Term $term ): array => array(
				'id'    => (int) $term->term_id,
				'slug'  => $term->slug,
				'name'  => $term->name,
				'count' => $term->count,
			),
			$terms
		);
	}

	/** Indexed catalogue-wide price range. */
	private function price_range(): array {
		$default = array(
			'min' => 0,
			'max' => 0,
		);
		if ( ! function_exists( 'wc_get_price_decimals' ) ) {
			return $default;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- get() wraps this indexed aggregate in a 15-minute catalogue-data transient.
		$result = $wpdb->get_row(
			"SELECT FLOOR(MIN(product_lookup.min_price)) AS min_price,
				CEIL(MAX(product_lookup.max_price)) AS max_price
			FROM {$wpdb->wc_product_meta_lookup} product_lookup
			INNER JOIN {$wpdb->posts} posts ON product_lookup.product_id = posts.ID
			WHERE posts.post_type = 'product'
			AND posts.post_status = 'publish'
			AND product_lookup.max_price > 0"
		);

		if ( ! $result || ! $result->min_price ) {
			return $default;
		}

		return array(
			'min' => (int) $result->min_price,
			'max' => (int) $result->max_price,
		);
	}

	/** Stock statuses exposed by the filter UI. */
	private function stock_statuses(): array {
		return array(
			array(
				'value' => 'instock',
				'label' => __( 'In stock', 'aggressive-apparel' ),
			),
			array(
				'value' => 'outofstock',
				'label' => __( 'Out of stock', 'aggressive-apparel' ),
			),
			array(
				'value' => 'onbackorder',
				'label' => __( 'On Backorder', 'aggressive-apparel' ),
			),
		);
	}
}

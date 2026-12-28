<?php
/**
 * Related Products
 *
 * WooCommerce relates products that share a category. A merchandising category
 * such as Sales says nothing about what a product is, so it would relate a
 * hoodie to any discounted hat.
 *
 * @package Aggressive_Apparel\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps merchandising categories out of related-product matching.
 */
class Related_Products {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'woocommerce_get_related_product_cat_terms', array( $this, 'category_terms' ) );
	}

	/**
	 * Drop merchandising categories from the terms a product is matched on.
	 *
	 * A product filed under nothing else keeps them, so it still has relations.
	 *
	 * @param mixed $term_ids Category term IDs of the product.
	 * @return int[]
	 */
	public function category_terms( $term_ids ): array {
		$term_ids = is_array( $term_ids ) ? array_values( array_map( 'intval', $term_ids ) ) : array();

		/**
		 * Product category slugs that do not make two products related.
		 *
		 * @param string[] $slugs Category slugs.
		 */
		$slugs = (array) apply_filters( 'aggressive_apparel_related_ignored_categories', array( Sale_Category::TERM_SLUG ) );

		// An empty slug list would make get_terms() return every category.
		if ( array() === $term_ids || array() === $slugs ) {
			return $term_ids;
		}

		$ignored = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'slug'       => $slugs,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( ! is_array( $ignored ) ) {
			return $term_ids;
		}

		$kept = array_values( array_diff( $term_ids, array_map( 'intval', $ignored ) ) );

		return array() !== $kept ? $kept : $term_ids;
	}
}

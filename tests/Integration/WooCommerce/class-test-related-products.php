<?php
/**
 * Related Products Integration Tests
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Related_Products;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * A shared Sales category alone does not relate two products.
 */
class Test_Related_Products extends WP_UnitTestCase {

	/**
	 * Category IDs by slug.
	 *
	 * @var array<string, int>
	 */
	private array $categories = array();

	/**
	 * Create the categories.
	 */
	public function set_up(): void {
		parent::set_up();

		( new Related_Products() )->init();

		foreach ( array( 'sales', 'hoodies', 'accessories' ) as $slug ) {
			$term                      = self::factory()->term->create_and_get(
				array(
					'taxonomy' => 'product_cat',
					'slug'     => $slug,
					'name'     => ucfirst( $slug ),
				)
			);
			$this->categories[ $slug ] = (int) $term->term_id;
		}
	}

	/**
	 * A hoodie on sale relates to hoodies, not to a discounted hat.
	 */
	public function test_relates_by_real_category_only(): void {
		$hoodie       = $this->product( array( 'hoodies', 'sales' ) );
		$other_hoodie = $this->product( array( 'hoodies' ) );
		$sale_hat     = $this->product( array( 'accessories', 'sales' ) );

		$related = array_map( 'intval', wc_get_related_products( $hoodie, 10 ) );

		$this->assertContains( $other_hoodie, $related );
		$this->assertNotContains( $sale_hat, $related );
	}

	/**
	 * A product filed only under Sales still has relations.
	 */
	public function test_sales_only_product_keeps_its_relations(): void {
		$only_sales = $this->product( array( 'sales' ) );
		$sale_hat   = $this->product( array( 'accessories', 'sales' ) );

		$this->assertContains( $sale_hat, array_map( 'intval', wc_get_related_products( $only_sales, 10 ) ) );
	}

	/**
	 * Create a published product.
	 *
	 * @param string[] $slugs Category slugs.
	 * @return int Product ID.
	 */
	private function product( array $slugs ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '10' );
		$product->set_category_ids( array_values( array_intersect_key( $this->categories, array_flip( $slugs ) ) ) );

		return $product->save();
	}
}

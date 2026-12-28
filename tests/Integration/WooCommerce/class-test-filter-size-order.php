<?php
/**
 * Filter Size Order Integration Tests
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Product_Filter_Data;
use WP_UnitTestCase;

/**
 * The catalog filter lists sizes smallest first, however the terms were added.
 */
class Test_Filter_Size_Order extends WP_UnitTestCase {

	/**
	 * Register the size taxonomy.
	 */
	public function set_up(): void {
		parent::set_up();

		register_taxonomy( 'pa_size', 'product' );
		wp_cache_flush();
	}

	/**
	 * Alphabetical insertion order comes out in size order.
	 */
	public function test_sizes_are_listed_smallest_first(): void {
		foreach ( array( '2XL', '2XS', 'L', 'M', 'One Size', 'S', 'XL', 'XS' ) as $name ) {
			self::factory()->term->create(
				array(
					'taxonomy' => 'pa_size',
					'name'     => $name,
				)
			);
		}

		$data = new Product_Filter_Data();
		$data->flush();

		$this->assertSame(
			array( '2XS', 'XS', 'S', 'M', 'L', 'XL', '2XL', 'One Size' ),
			array_column( $data->get()['sizeTerms'], 'name' )
		);
	}
}

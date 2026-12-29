<?php
/**
 * Size order wherever WooCommerce lists a product's sizes.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Size_Option_Sorter;
use WP_UnitTestCase;

/**
 * Sizes read smallest first: XXS, S, M, L, XL, XXL, 3XL.
 */
class Test_Size_Order extends WP_UnitTestCase {

	/** Sizes as an admin might have entered them. */
	private const ENTERED = array( '3XL', 'XL', 'XXL', 'S', 'XXS', 'L', 'M' );

	/** The same, smallest first. */
	private const SORTED = array( 'XXS', 'S', 'M', 'L', 'XL', 'XXL', '3XL' );

	/** The expected order, shared with the Quick View script. */
	public function test_the_shared_order(): void {
		$json     = (string) file_get_contents( get_template_directory() . '/src/interactivity/quick-view/size-order.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Local theme file.
		$contract = json_decode( $json, true );
		$sizes    = $contract['smallestFirst'];
		sort( $sizes );
		usort( $sizes, array( Size_Option_Sorter::class, 'compare' ) );

		$this->assertSame( $contract['smallestFirst'], $sizes );
		foreach ( $contract['sameSize'] as list( $letters, $numbered ) ) {
			$this->assertSame( 0, Size_Option_Sorter::compare( $letters, $numbered ), "$letters / $numbered" );
		}
	}

	/** WooCommerce's term query feeds the variation chips and the info table. */
	public function test_product_size_terms_are_sorted(): void {
		// An earlier test may have left the taxonomy registered without an attribute.
		unregister_taxonomy( 'pa_size' );
		$attribute_id = wc_create_attribute(
			array(
				'name' => 'Size',
				'slug' => 'size',
			)
		);
		$this->assertIsInt( $attribute_id );
		register_taxonomy( 'pa_size', 'product' );
		$ids = array();
		foreach ( self::ENTERED as $name ) {
			$ids[] = self::factory()->term->create(
				array(
					'taxonomy' => 'pa_size',
					'name'     => $name,
				)
			);
		}

		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( $attribute_id );
		$attribute->set_name( 'pa_size' );
		$attribute->set_options( $ids );
		$attribute->set_visible( true );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Sized tee' );
		$product->set_attributes( array( $attribute ) );
		$product->save();
		( new Size_Option_Sorter() )->init();

		$this->assertSame( self::SORTED, wc_get_product_terms( $product->get_id(), 'pa_size', array( 'fields' => 'names' ) ) );
		$this->assertSame(
			self::SORTED,
			wp_list_pluck( wc_get_product_terms( $product->get_id(), 'pa_size', array( 'fields' => 'all' ) ), 'name' )
		);
		ob_start();
		wc_display_product_attributes( $product );
		$this->assertStringContainsString( implode( ', ', self::SORTED ), wp_strip_all_tags( (string) ob_get_clean() ) );
	}

	/** A size typed on the product itself never reaches the term query. */
	public function test_custom_size_attribute_is_sorted_in_the_info_table(): void {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( self::ENTERED );
		$attribute->set_visible( true );
		$product = new \WC_Product_Simple();
		$product->set_attributes( array( $attribute ) );
		( new Size_Option_Sorter() )->init();

		ob_start();
		wc_display_product_attributes( $product );

		$this->assertStringContainsString( implode( ', ', self::SORTED ), wp_strip_all_tags( (string) ob_get_clean() ) );
	}
}

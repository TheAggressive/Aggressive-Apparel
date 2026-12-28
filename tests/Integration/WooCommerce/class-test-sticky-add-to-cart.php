<?php
/**
 * Sticky add-to-cart integration tests.
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Sticky_Add_To_Cart;
use WP_UnitTestCase;

/**
 * Verify the server-rendered accessibility and hydration contract.
 */
final class Test_Sticky_Add_To_Cart extends WP_UnitTestCase {

	/**
	 * Product created for the current test.
	 *
	 * @var int
	 */
	private int $product_id = 0;

	/**
	 * Create a product page context.
	 */
	public function setUp(): void {
		parent::setUp();

		$product = new \WC_Product_Simple();
		$product->set_name( 'Sticky Cart Test Product' );
		$product->set_status( 'publish' );
		$product->set_regular_price( '42' );
		$this->product_id = $product->save();

		$this->go_to( get_permalink( $this->product_id ) );
	}

	/**
	 * Remove the product fixture.
	 */
	public function tearDown(): void {
		if ( $this->product_id > 0 && function_exists( 'wc_delete_product' ) ) {
			wc_delete_product( $this->product_id, true );
		}

		parent::tearDown();
	}

	/**
	 * Hidden SSR markup must be non-interactive until hydration reveals it.
	 */
	public function test_hidden_bar_exposes_reactive_accessibility_contract(): void {
		$sticky_cart = new Sticky_Add_To_Cart();

		ob_start();
		$sticky_cart->render_sticky_bar();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'class="aa-sticky-cart ', $html );
		$this->assertStringContainsString( 'data-wp-init="callbacks.init"', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
		$this->assertStringContainsString( 'data-wp-bind--aria-hidden="state.ariaHidden"', $html );
		$this->assertMatchesRegularExpression(
			'/<div\s+class="aa-sticky-cart[^"]*"[^>]*\sinert(?:\s|>)/s',
			$html
		);
		$this->assertStringContainsString( 'data-wp-bind--inert="!state.isVisible"', $html );
		$this->assertSame(
			2,
			substr_count( $html, 'aggressive-apparel-button--sm' ),
			'Both simple-product Sticky Cart CTAs should use the shared Small button recipe.'
		);
	}

	/**
	 * A shared attribute's options are slugs; the drawer shows their names.
	 */
	public function test_drawer_options_show_term_names(): void {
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
		$term = self::factory()->term->create_and_get(
			array(
				'taxonomy' => 'pa_size',
				'name'     => '12″',
			)
		);

		$attribute = new \WC_Product_Attribute();
		$attribute->set_id( $attribute_id );
		$attribute->set_name( 'pa_size' );
		$attribute->set_options( array( $term->term_id ) );
		$attribute->set_variation( true );
		$product = new \WC_Product_Variable();
		$product->set_name( 'Sized Sticky Product' );
		$product->set_attributes( array( $attribute ) );
		$product_id = $product->save();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $product_id );
		$variation->set_attributes( array( 'pa_size' => $term->slug ) );
		$variation->set_regular_price( '20' );
		$variation->save();
		\WC_Product_Variable::sync( $product_id );

		$this->go_to( get_permalink( $product_id ) );
		ob_start();
		( new Sticky_Add_To_Cart() )->render_sticky_bar();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<span class="aa-sticky-cart__drawer-option-name">12″</span>', $html );
		$this->assertStringContainsString( 'data-value="' . esc_attr( $term->slug ) . '"', $html );
	}
}

<?php
/**
 * WooPayments appearance tests.
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Wcpay_Appearance;
use WP_UnitTestCase;

/**
 * Saved payment colors are cleared wherever WooPayments draws.
 */
final class Test_Wcpay_Appearance extends WP_UnitTestCase {

	/**
	 * A product page clears the saved colors before WooPayments reads them.
	 *
	 * @return void
	 */
	public function test_product_pages_clear_saved_payment_colors(): void {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Priced Tee' );
		$product->save();

		$this->go_to( get_permalink( $product->get_id() ) );

		$this->assertStringContainsString( 'wcpay_appearance_', $this->printed() );
	}

	/**
	 * Pages without a payment widget are left alone.
	 *
	 * @return void
	 */
	public function test_other_pages_print_nothing(): void {
		$this->go_to( get_permalink( self::factory()->post->create() ) );

		$this->assertSame( '', $this->printed() );
	}

	/**
	 * Capture what the class prints in the head.
	 *
	 * @return string
	 */
	private function printed(): string {
		ob_start();
		( new Wcpay_Appearance() )->print_wcpay_appearance_bootstrap();

		return (string) ob_get_clean();
	}
}

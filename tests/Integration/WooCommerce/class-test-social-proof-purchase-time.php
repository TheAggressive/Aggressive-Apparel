<?php
/**
 * Social proof purchase time tests.
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Social_Proof;
use ReflectionMethod;
use WP_UnitTestCase;

/**
 * Only recent purchases say when they happened.
 */
final class Test_Social_Proof_Purchase_Time extends WP_UnitTestCase {

	/**
	 * A week-old purchase is dated; an older one is shown without a date.
	 *
	 * @return void
	 */
	public function test_purchases_older_than_a_week_carry_no_time(): void {
		$this->order_placed( '2 days', 'Recent Tee' );
		$this->order_placed( '7 days', 'Week Old Tee' );
		$this->order_placed( '30 days', 'Old Tee' );

		$build = new ReflectionMethod( Social_Proof::class, 'build_purchase_notifications' );
		$times = array();
		foreach ( $build->invoke( new Social_Proof() ) as $entry ) {
			foreach ( array( 'Recent Tee', 'Week Old Tee', 'Old Tee' ) as $name ) {
				if ( str_contains( $entry['message'], $name ) ) {
					$times[ $name ] = $entry['time'];
				}
			}
		}

		$this->assertSame(
			array(
				'Recent Tee'   => '2 days ago',
				'Week Old Tee' => '1 week ago',
				'Old Tee'      => '',
			),
			$times
		);
	}

	/**
	 * Save a completed order for one product.
	 *
	 * @param string $age  How long ago, e.g. "2 days".
	 * @param string $name Product name.
	 * @return void
	 */
	private function order_placed( string $age, string $name ): void {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( '20' );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product );
		$order->set_date_created( strtotime( '-' . $age ) );
		$order->set_status( 'completed' );
		$order->save();
	}
}

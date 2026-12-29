<?php
/**
 * Badge admin palette tests.
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Badge_Palette;
use WP_UnitTestCase;

/**
 * The badge screen gets every theme color it offers.
 */
final class Test_Badge_Palette extends WP_UnitTestCase {

	/**
	 * Adaptive and solid theme colors reach the admin preset variables.
	 *
	 * @return void
	 */
	public function test_theme_colors_are_declared_for_the_badge_screen(): void {
		$css = Badge_Palette::root_css();

		$this->assertMatchesRegularExpression( '/--wp--preset--color--surface:light-dark\(rgb\([0-9 ]+\),rgb\([0-9 ]+\)\)/', $css );
		$this->assertMatchesRegularExpression( '/--wp--preset--color--success:rgb\([0-9 ]+\)/', $css );
		$this->assertMatchesRegularExpression( '/--wp--preset--color--light-gray:rgb\([0-9 ]+\)/', $css );
	}
}

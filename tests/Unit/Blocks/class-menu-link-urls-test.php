<?php
/**
 * Menu links go straight to their page.
 *
 * @package Aggressive_Apparel\Tests\Unit\Blocks
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Unit\Blocks;

use WP_UnitTestCase;

/** An internal menu URL without its trailing slash costs every click a redirect. */
class Menu_Link_Urls_Test extends WP_UnitTestCase {

	/**
	 * Theme parts that hold menus.
	 *
	 * @return array<string, array{string}>
	 */
	public static function parts(): array {
		return array(
			'header'     => array( 'header' ),
			'mobile nav' => array( 'mobile-nav' ),
			'footer'     => array( 'footer' ),
		);
	}

	/**
	 * Every internal menu link in a part ends its path with a slash.
	 *
	 * @dataProvider parts
	 * @param string $part Template part slug.
	 */
	public function test_part_menu_links_need_no_redirect( string $part ): void {
		$urls = array();
		$walk = function ( array $blocks ) use ( &$walk, &$urls ): void {
			foreach ( $blocks as $block ) {
				if ( isset( $block['attrs']['url'] ) && str_contains( (string) $block['blockName'], 'nav' ) ) {
					$urls[] = (string) $block['attrs']['url'];
				}
				$walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( (string) file_get_contents( get_template_directory() . "/parts/{$part}.html" ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.

		$this->assert_no_redirects( $urls );
	}

	/**
	 * The footer columns pattern renders links that need no redirect.
	 */
	public function test_footer_columns_links_need_no_redirect(): void {
		ob_start();
		require get_template_directory() . '/patterns/footer-columns.php';
		preg_match_all( '/href="([^"]+)"/', (string) ob_get_clean(), $matches );

		$this->assert_no_redirects( $matches[1] );
	}

	/**
	 * Assert that each root-relative URL has a trailing slash on its path.
	 *
	 * @param string[] $urls Link targets.
	 */
	private function assert_no_redirects( array $urls ): void {
		$internal = array_filter( $urls, static fn( string $url ): bool => str_starts_with( $url, '/' ) );
		$this->assertNotEmpty( $internal );

		foreach ( $internal as $url ) {
			$this->assertStringEndsWith( '/', (string) wp_parse_url( $url, PHP_URL_PATH ), $url );
		}
	}
}

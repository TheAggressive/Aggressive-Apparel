<?php
/**
 * Gallery Thumbnail Sizes Integration Tests
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Catalog_Image_Loading;
use WP_UnitTestCase;

/**
 * Gallery thumbnails ask for files their own width.
 */
class Test_Gallery_Thumbnail_Sizes extends WP_UnitTestCase {

	/** Lazy thumbnails size themselves; other images are left alone. */
	public function test_thumbnails_declare_their_own_width(): void {
		$thumb = $this->image( 'wc-block-product-gallery-thumbnails__thumbnail__image', 'lazy' );
		$eager = $this->image( 'wc-block-product-gallery-thumbnails__thumbnail__image', 'eager' );
		$other = $this->image( 'wp-post-image', 'lazy' );

		$html = ( new Catalog_Image_Loading() )->size_gallery_thumbnails(
			$thumb . $thumb . $eager . $other,
			array( 'attrs' => array( 'thumbnailSize' => '15%' ) )
		);

		$this->assertSame( 2, substr_count( $html, 'sizes="auto, max(100px, 15vw)"' ) );
		$this->assertStringContainsString( $eager . $other, $html );
	}

	/** The fallback follows the editor's setting, and WooCommerce's default. */
	public function test_the_fallback_grows_with_the_thumbnail_size(): void {
		$thumb  = $this->image( 'wc-block-product-gallery-thumbnails__thumbnail__image', 'lazy' );
		$loader = new Catalog_Image_Loading();

		$this->assertStringContainsString(
			'max(100px, 33vw)',
			$loader->size_gallery_thumbnails( $thumb, array( 'attrs' => array( 'thumbnailSize' => '33%' ) ) )
		);
		$this->assertStringContainsString( 'max(100px, 25vw)', $loader->size_gallery_thumbnails( $thumb, array() ) );
	}

	/**
	 * An image as the thumbnails block prints it.
	 *
	 * @param string $class_name Image class.
	 * @param string $loading    Loading attribute.
	 */
	private function image( string $class_name, string $loading ): string {
		return sprintf(
			'<img class="%s" srcset="a.jpg 300w, b.jpg 1200w" sizes="(max-width: 300px) 100vw, 300px" loading="%s" />',
			$class_name,
			$loading
		);
	}
}

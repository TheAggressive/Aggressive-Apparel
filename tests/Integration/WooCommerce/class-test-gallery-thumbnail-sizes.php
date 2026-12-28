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

	/** Every thumbnail gets the thumbnail width; other images are left alone. */
	public function test_thumbnails_declare_their_own_width(): void {
		$image = '<img class="%s" srcset="a.jpg 300w, b.jpg 1200w" sizes="(max-width: 300px) 100vw, 300px" />';
		$thumb = sprintf( $image, 'wc-block-product-gallery-thumbnails__thumbnail__image' );
		$other = sprintf( $image, 'wp-post-image' );

		$html = ( new Catalog_Image_Loading() )->size_gallery_thumbnails( $thumb . $thumb . $other );

		$this->assertSame( 2, substr_count( $html, 'sizes="100px"' ) );
		$this->assertStringContainsString( $other, $html );
	}
}

import { test, expect } from '@playwright/test';
import { wpCli } from './wp-cli';

/**
 * Gallery thumbnails fetch a file that suits the size they are drawn: sharp on
 * a dense phone screen, and no full-size photo for a thumbnail.
 */

let productId = 0;
let permalink = '';

test.use( { storageState: { cookies: [], origins: [] } } );

test.beforeAll( () => {
	const created = JSON.parse(
		wpCli( [
			'eval',
			`require_once ABSPATH . 'wp-admin/includes/image.php';
			$ids = array();
			foreach ( range( 1, 4 ) as $i ) {
				$image = imagecreatetruecolor( 1200, 1500 );
				imagefilledrectangle( $image, 0, 0, 1199, 1499, imagecolorallocate( $image, 40 * $i, 90, 90 ) );
				ob_start();
				imagejpeg( $image );
				$upload = wp_upload_bits( "e2e-gallery-{$i}.jpg", null, ob_get_clean() );
				$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $upload['file'] );
				wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
				$ids[] = $id;
			}
			$product = new WC_Product_Simple();
			$product->set_name( 'E2E Gallery Thumbnails' );
			$product->set_regular_price( '10' );
			$product->set_image_id( $ids[0] );
			$product->set_gallery_image_ids( array_slice( $ids, 1 ) );
			$product->save();
			echo wp_json_encode( array( 'id' => $product->get_id(), 'url' => $product->get_permalink() ) );`,
		] )
	);
	productId = created.id;
	permalink = created.url;
} );

test.afterAll( () => {
	if ( productId ) {
		wpCli( [
			'eval',
			`$product = wc_get_product( ${ productId } );
			foreach ( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) as $id ) {
				wp_delete_attachment( $id, true );
			}
			$product->delete( true );`,
		] );
	}
} );

for ( const screen of [
	{ name: 'phone', width: 390, height: 844, deviceScaleFactor: 3 },
	{ name: 'desktop', width: 1440, height: 900, deviceScaleFactor: 1 },
] ) {
	test( `thumbnails are sharp and right-sized on a ${ screen.name }`, async ( {
		browser,
		baseURL,
	} ) => {
		const context = await browser.newContext( {
			baseURL,
			viewport: { width: screen.width, height: screen.height },
			deviceScaleFactor: screen.deviceScaleFactor,
		} );
		const page = await context.newPage();
		await page.goto( permalink );

		const thumbnails = page.locator(
			'.wc-block-product-gallery-thumbnails img'
		);
		await expect( thumbnails ).toHaveCount( 4 );
		await thumbnails.first().scrollIntoViewIfNeeded();
		await expect
			.poll( () =>
				thumbnails.evaluateAll( ( images ) =>
					images.every( ( image ) =>
						Boolean( ( image as HTMLImageElement ).currentSrc )
					)
				)
			)
			.toBe( true );

		const sizes = await thumbnails.evaluateAll( ( images ) =>
			( images as HTMLImageElement[] ).map( ( image ) => {
				const chosen = image.srcset
					.split( ',' )
					.map( ( candidate ) => candidate.trim().split( ' ' ) )
					.find(
						( [ url ] ) =>
							new URL( url, location.href ).href ===
							image.currentSrc
					);
				return {
					file: Number.parseInt( chosen?.[ 1 ] ?? '0', 10 ),
					drawn:
						image.getBoundingClientRect().width * devicePixelRatio,
				};
			} )
		);
		for ( const { file, drawn } of sizes ) {
			expect( drawn ).toBeGreaterThan( 0 );
			// Sharp: at least the pixels on screen (WooCommerce's sizes step).
			expect( file ).toBeGreaterThanOrEqual( drawn * 0.9 );
			// Not wasteful: never more than twice that, or the 300px crop.
			expect( file ).toBeLessThanOrEqual( Math.max( 300, drawn * 2 ) );
		}

		// Choosing a thumbnail still switches the gallery.
		await thumbnails.nth( 2 ).click();
		await expect( thumbnails.nth( 2 ) ).toHaveClass( /--is-active/ );
		await context.close();
	} );
}

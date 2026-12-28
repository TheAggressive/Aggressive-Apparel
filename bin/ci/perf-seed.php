<?php
/**
 * Fill the speed-budget store: enough products with photo-sized images that
 * the home, shop and product pages weigh what a real catalog weighs. Runs
 * with `wp eval-file` against the disposable CI database only.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/image.php';

// A seeded generator: every run builds the same images.
// phpcs:disable WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand, WordPress.WP.AlternativeFunctions.rand_mt_rand
mt_srand( 1 );

for ( $aa_index = 1; $aa_index <= 12; $aa_index++ ) {
	// Random blocks, so the JPEG compresses about as much as a photograph.
	$aa_image = imagecreatetruecolor( 1200, 1500 );
	for ( $aa_x = 0; $aa_x < 1200; $aa_x += 12 ) {
		for ( $aa_y = 0; $aa_y < 1500; $aa_y += 12 ) {
			$aa_shade = mt_rand( 40, 200 );
			imagefilledrectangle( $aa_image, $aa_x, $aa_y, $aa_x + 11, $aa_y + 11, imagecolorallocate( $aa_image, $aa_shade, $aa_shade, $aa_shade ) );
		}
	}
	ob_start();
	imagejpeg( $aa_image, null, 75 );
	$aa_upload = wp_upload_bits( "perf-product-{$aa_index}.jpg", null, (string) ob_get_clean() );
	if ( ! empty( $aa_upload['error'] ) ) {
		throw new RuntimeException( (string) $aa_upload['error'] );
	}
	$aa_attachment = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => "Perf product {$aa_index}",
			'post_status'    => 'inherit',
		),
		$aa_upload['file']
	);
	wp_update_attachment_metadata( $aa_attachment, wp_generate_attachment_metadata( $aa_attachment, $aa_upload['file'] ) );

	$aa_product = new WC_Product_Simple();
	$aa_product->set_name( "Perf Tee {$aa_index}" );
	$aa_product->set_regular_price( '29.99' );
	$aa_product->set_description( str_repeat( 'A heavyweight tee with a printed graphic. ', 12 ) );
	$aa_product->set_image_id( $aa_attachment );
	$aa_product->save();
}

// The enhancements a trading store runs with, so their weight is measured.
update_option(
	'aggressive_apparel_wc_features',
	array_fill_keys( array( 'product_filters', 'load_more', 'quick_view', 'wishlist', 'sticky_add_to_cart', 'price_display' ), 1 )
);
update_option( 'woocommerce_coming_soon', 'no' );

echo "perf: seeded 12 products\n";

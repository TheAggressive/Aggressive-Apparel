<?php
/**
 * Fill the speed-budget store the way the real catalog is filled: variable
 * products with several photo-sized images each, so the home, shop and product
 * pages weigh what a real store's pages weigh. Runs through `wp eval` against
 * the disposable CI database only.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/image.php';

// A seeded generator: every run builds the same images.
// phpcs:disable WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand, WordPress.WP.AlternativeFunctions.rand_mt_rand
mt_srand( 1 );

// Random blocks, so the JPEG compresses about as much as a photograph.
$aa_photo = static function ( string $name ): int {
	$image = imagecreatetruecolor( 1200, 1500 );
	for ( $x = 0; $x < 1200; $x += 12 ) {
		for ( $y = 0; $y < 1500; $y += 12 ) {
			$shade = mt_rand( 40, 200 );
			imagefilledrectangle( $image, $x, $y, $x + 11, $y + 11, imagecolorallocate( $image, $shade, $shade, $shade ) );
		}
	}
	ob_start();
	imagejpeg( $image, null, 75 );
	$upload = wp_upload_bits( "{$name}.jpg", null, (string) ob_get_clean() );
	if ( ! empty( $upload['error'] ) ) {
		throw new RuntimeException( (string) $upload['error'] );
	}
	$attachment = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $name,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $upload['file'] ) );

	return (int) $attachment;
};

// Shared by every gallery: one product page loads them all either way.
$aa_gallery = array( $aa_photo( 'perf-back' ), $aa_photo( 'perf-detail' ), $aa_photo( 'perf-worn' ) );

for ( $aa_index = 1; $aa_index <= 12; $aa_index++ ) {
	$aa_size = new WC_Product_Attribute();
	$aa_size->set_name( 'Size' );
	$aa_size->set_options( array( 'S', 'M', 'L', 'XL' ) );
	$aa_size->set_visible( true );
	$aa_size->set_variation( true );

	$aa_product = new WC_Product_Variable();
	$aa_product->set_name( "Perf Tee {$aa_index}" );
	$aa_product->set_description( str_repeat( 'A heavyweight tee with a printed graphic. ', 12 ) );
	$aa_product->set_image_id( $aa_photo( "perf-product-{$aa_index}" ) );
	$aa_product->set_gallery_image_ids( $aa_gallery );
	$aa_product->set_attributes( array( $aa_size ) );
	$aa_product->save();

	foreach ( array( 'S', 'M', 'L', 'XL' ) as $aa_option ) {
		$aa_variation = new WC_Product_Variation();
		$aa_variation->set_parent_id( $aa_product->get_id() );
		$aa_variation->set_attributes( array( 'size' => $aa_option ) );
		$aa_variation->set_regular_price( '29.99' );
		$aa_variation->save();
	}
	WC_Product_Variable::sync( $aa_product->get_id() );
}

// The enhancements a trading store runs with, so their weight is measured.
update_option(
	'aggressive_apparel_wc_features',
	array_fill_keys( array( 'product_filters', 'load_more', 'quick_view', 'wishlist', 'sticky_add_to_cart', 'price_display' ), 1 )
);
update_option( 'woocommerce_coming_soon', 'no' );

echo "perf: seeded 12 variable products\n";

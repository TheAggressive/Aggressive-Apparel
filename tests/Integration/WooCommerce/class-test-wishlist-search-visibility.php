<?php
/**
 * Wishlist Search Visibility Integration Tests
 *
 * @package Aggressive_Apparel\Tests\Integration\WooCommerce
 */

declare(strict_types=1);

namespace Aggressive_Apparel\Tests\Integration\WooCommerce;

use Aggressive_Apparel\WooCommerce\Wishlist;
use Aggressive_Apparel\WooCommerce\Feature_Settings;
use Aggressive_Apparel\WooCommerce\Wishlist_Search_Visibility;
use WP_UnitTestCase;

/**
 * The wishlist page is noindex and absent from sitemaps; other pages are not.
 */
class Test_Wishlist_Search_Visibility extends WP_UnitTestCase {

	/**
	 * Class under test.
	 *
	 * @var Wishlist_Search_Visibility
	 */
	private Wishlist_Search_Visibility $visibility;

	/**
	 * Wishlist page ID.
	 *
	 * @var int
	 */
	private int $wishlist_id = 0;

	/**
	 * An unrelated page ID.
	 *
	 * @var int
	 */
	private int $other_id = 0;

	/**
	 * Set up each test.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->visibility  = new Wishlist_Search_Visibility();
		$this->wishlist_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->other_id    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( Wishlist::PAGE_ID_OPTION, $this->wishlist_id );
	}

	/**
	 * The wishlist page is noindex with and without Rank Math.
	 */
	public function test_wishlist_page_is_noindex(): void {
		$this->go_to( (string) get_permalink( $this->wishlist_id ) );

		$this->assertSame( array( 'noindex' => true ), $this->visibility->core_robots( array( 'index' => true ) ) );
		$this->assertSame( 'noindex', $this->visibility->robots( array( 'index' => 'index' ) )['index'] );
	}

	/**
	 * Every other page is left alone, including when no wishlist page exists.
	 */
	public function test_other_pages_stay_indexable(): void {
		$this->go_to( (string) get_permalink( $this->other_id ) );

		$this->assertSame( 'index', $this->visibility->robots( array( 'index' => 'index' ) )['index'] );

		delete_option( Wishlist::PAGE_ID_OPTION );
		$this->assertSame( array(), $this->visibility->core_robots( array() ) );
	}

	/**
	 * The page stays published when the feature is off, and stays hidden.
	 */
	public function test_page_is_noindex_with_the_feature_off(): void {
		$this->assertFalse( Feature_Settings::is_enabled( 'wishlist' ) );
		$this->go_to( (string) get_permalink( $this->wishlist_id ) );

		$this->assertTrue( apply_filters( 'wp_robots', array( 'index' => true ) )['noindex'] ?? false );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math's hook.
		$this->assertSame( 'noindex', apply_filters( 'rank_math/frontend/robots', array( 'index' => 'index' ) )['index'] );
	}

	/**
	 * Both sitemaps leave the wishlist page out and keep the rest.
	 */
	public function test_wishlist_page_is_left_out_of_sitemaps(): void {
		$entry = array( 'loc' => 'https://example.test/page/' );

		$this->assertFalse( $this->visibility->sitemap_entry( $entry, 'post', get_post( $this->wishlist_id ) ) );
		$this->assertSame( $entry, $this->visibility->sitemap_entry( $entry, 'post', get_post( $this->other_id ) ) );
		$this->assertSame( $entry, $this->visibility->sitemap_entry( $entry, 'term', (object) array( 'ID' => $this->wishlist_id ) ) );

		$this->assertSame( array( $this->wishlist_id ), $this->visibility->core_sitemap_args( array(), 'page' )['post__not_in'] );
		$this->assertSame( array(), $this->visibility->core_sitemap_args( array(), 'post' ) );
	}
}

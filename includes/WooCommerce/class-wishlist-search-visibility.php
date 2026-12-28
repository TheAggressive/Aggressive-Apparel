<?php
/**
 * Keeps the wishlist page out of search results.
 *
 * The page is empty until the visitor's browser fills it, so a search engine
 * only ever sees an empty list.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Noindexes the wishlist page and drops it from XML sitemaps.
 */
class Wishlist_Search_Visibility {

	/**
	 * Register hooks for both WordPress core and Rank Math.
	 */
	public function init(): void {
		add_filter( 'wp_robots', array( $this, 'core_robots' ) );
		add_filter( 'rank_math/frontend/robots', array( $this, 'robots' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'core_sitemap_args' ), 10, 2 );
		add_filter( 'rank_math/sitemap/entry', array( $this, 'sitemap_entry' ), 10, 3 );
	}

	/**
	 * Robots directives without an SEO plugin.
	 *
	 * @param array<string, bool|string> $robots WordPress robots directives.
	 * @return array<string, bool|string>
	 */
	public function core_robots( array $robots ): array {
		if ( $this->is_wishlist_request() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
		}

		return $robots;
	}

	/**
	 * Robots directives under Rank Math.
	 *
	 * @param array<string, string> $robots Robots directives.
	 * @return array<string, string>
	 */
	public function robots( $robots ): array {
		$robots = is_array( $robots ) ? $robots : array();
		if ( $this->is_wishlist_request() ) {
			$robots['index'] = 'noindex';
		}

		return $robots;
	}

	/**
	 * Leave the page out of the core sitemap.
	 *
	 * @param array<string, mixed> $args      Sitemap query arguments.
	 * @param string               $post_type Post type being listed.
	 * @return array<string, mixed>
	 */
	public function core_sitemap_args( array $args, string $post_type ): array {
		$page_id = Wishlist::get_page_id();
		if ( 'page' === $post_type && $page_id > 0 ) {
			$excluded   = (array) ( $args['post__not_in'] ?? array() );
			$excluded[] = $page_id;
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One ID, on a sitemap query only.
			$args['post__not_in'] = $excluded;
		}

		return $args;
	}

	/**
	 * Leave the page out of Rank Math's sitemap.
	 *
	 * @param mixed  $entry  Sitemap entry.
	 * @param string $type   Object type.
	 * @param mixed  $source Object the entry was built from.
	 * @return mixed False drops the entry.
	 */
	public function sitemap_entry( $entry, $type, $source ) {
		if ( 'post' !== $type || ! is_object( $source ) || ! isset( $source->ID ) ) {
			return $entry;
		}

		$page_id = Wishlist::get_page_id();

		return $page_id > 0 && (int) $source->ID === $page_id ? false : $entry;
	}

	/**
	 * Whether the current request is the wishlist page.
	 */
	private function is_wishlist_request(): bool {
		$page_id = Wishlist::get_page_id();

		// is_page( 0 ) matches every page, so the ID has to be real.
		return $page_id > 0 && is_page( $page_id );
	}
}

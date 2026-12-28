<?php
/**
 * Price Display Class
 *
 * Replaces the default variable-product price range with smarter formatting:
 * collapses the "min–max" range to a single starting price with a configurable,
 * translatable prefix (e.g. "From $34.99") on both archives and product pages,
 * and appends "Save X%" on sale items. Amounts are always formatted through
 * `wc_price()` so the active WooCommerce currency, symbol placement, decimal and
 * thousand separators, and tax-display settings are respected — nothing is
 * hardcoded to a single locale.
 *
 * @package Aggressive_Apparel
 * @since 1.17.0
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Price Display
 *
 * @since 1.17.0
 */
class Price_Display {

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'woocommerce_get_price_html', array( $this, 'format_price_html' ), 20, 2 );

		// Client-rendered prices (Quick View, Wishlist, Recently Viewed,
		// Lookbook) show the same savings note the cards do.
		add_action( 'init', array( $this, 'register_store_api_data' ) );
	}

	/**
	 * Store API product-data namespace carrying the savings note.
	 */
	public const STORE_API_NAMESPACE = 'aggressive-apparel/pricing';

	/**
	 * Add each product's savings note to the Store API product response.
	 *
	 * @return void
	 */
	public function register_store_api_data(): void {
		Store_Api_Extension::register_product_data(
			self::STORE_API_NAMESPACE,
			static fn( \WC_Product $product ): array => array( 'savings' => self::savings_text( $product ) )
		);
	}

	/**
	 * The savings note for a reduced product ("Save 20%"), or '' when Smart
	 * Price Display is off, the product isn't on sale, or the wording needs a
	 * discount figure the product can't supply. The one source for the note
	 * on cards, the sticky bar and every client-rendered price.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string Plain text.
	 */
	public static function savings_text( \WC_Product $product ): string {
		if ( ! Feature_Settings::is_enabled( 'price_display' ) || ! $product->is_on_sale() ) {
			return '';
		}

		return Sale_Pricing::format_text(
			Feature_Settings::get_price_savings_text(),
			'',
			Sale_Pricing::get_discount_percentage( $product ),
		);
	}

	/**
	 * Format the price HTML for variable and on-sale products.
	 *
	 * @param string      $price   Default price HTML.
	 * @param \WC_Product $product Product object.
	 * @return string Modified price HTML.
	 */
	public function format_price_html( string $price, \WC_Product $product ): string {
		// Collapse the variable-product range to a single starting price on
		// both archives and product pages. WooCommerce still reveals the exact
		// variation price in the add-to-cart form once the shopper selects
		// their options, so the headline price stays clean and stable.
		$collapsed = self::from_price_html( $product );
		if ( null !== $collapsed ) {
			$price = $collapsed;
		}

		// Append the savings line on sale items. A product with no single
		// discount figure gets no savings line at all — the sale badge already
		// says it is reduced.
		$savings = self::savings_text( $product );
		if ( '' !== $savings ) {
			$price .= sprintf(
				' <span class="aggressive-apparel-price-save">%s</span>',
				esc_html( $savings ),
			);
		}

		return $price;
	}

	/**
	 * Whether Smart Price Display's range-collapse behaviour is active.
	 *
	 * Every surface that renders a variable-product price (product cards, the
	 * single product headline, Quick View, the sticky cart, Frequently Bought
	 * Together, …) consults this so the "From $X" treatment is applied — or
	 * withheld — everywhere at once.
	 *
	 * @return bool
	 */
	public static function is_range_collapse_enabled(): bool {
		return Feature_Settings::is_enabled( 'price_display' );
	}

	/**
	 * Price config for Interactivity stores that format variable prices client-side.
	 *
	 * Single source of truth for the flag + prefix seeded into `wp_interactivity_state`
	 * by the Quick View and Wishlist stores, so the "collapse ⇒ prefix, otherwise
	 * blank" rule is defined once and the feature flag is read a single time.
	 *
	 * @return array{collapseVariablePrice: bool, priceStartingPrefix: string}
	 */
	public static function interactivity_price_config(): array {
		$enabled = self::is_range_collapse_enabled();

		return array(
			'collapseVariablePrice' => $enabled,
			'priceStartingPrefix'   => $enabled ? Feature_Settings::get_price_starting_prefix() : '',
		);
	}

	/**
	 * Collapsed "starting price" markup for a variable product.
	 *
	 * Returns `null` — meaning "leave the native price untouched" — when the
	 * feature is off, the product is not variable, the minimum price is
	 * unavailable, or every variation shares the same price (no range to
	 * collapse, so no "from" prefix is added).
	 *
	 * @param \WC_Product $product Product object.
	 * @return string|null Collapsed price HTML, or null to keep the default.
	 */
	public static function from_price_html( \WC_Product $product ): ?string {
		$prices = self::resolve_from_prices( $product );

		if ( null === $prices ) {
			return null;
		}

		// On sale, strike through the same variation's regular price, as a
		// single-price product and the sticky bar do.
		$amount = $prices['regular'] > $prices['price']
			? wc_format_sale_price( (string) $prices['regular'], (string) $prices['price'] )
			: wc_price( $prices['price'] );

		return self::with_prefix( $amount );
	}

	/**
	 * Plain-text collapsed "starting price" for JS/state/aria contexts.
	 *
	 * Mirrors {@see self::from_price_html()} but strips markup and decodes
	 * entities so the string is safe to place in interactivity state or an
	 * `aria-label`. When `$regular` is true the regular (pre-sale) price of the
	 * same cheapest variation the "From" figure represents is used, so a
	 * struck-through "was" price never describes a different variation.
	 *
	 * Active and regular collapse together (both or neither): a caller that
	 * shows `<del>regular</del><ins>active</ins>` can never end up mixing a
	 * collapsed price with a native range.
	 *
	 * @param \WC_Product $product Product object.
	 * @param bool        $regular Use the regular (pre-sale) price.
	 * @return string|null Collapsed plain-text price, or null to keep the default.
	 */
	public static function from_price_text( \WC_Product $product, bool $regular = false ): ?string {
		$prices = self::resolve_from_prices( $product );

		if ( null === $prices ) {
			return null;
		}

		$amount = $regular ? $prices['regular'] : $prices['price'];
		$html   = self::with_prefix( wc_price( $amount ) );

		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Resolve the consistent active + regular "from" amounts, or null when N/A.
	 *
	 * Both come from Sale_Pricing::cheapest_variation_prices(), the same pair
	 * the "Save X%" line and the sale badge describe.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array{price: float, regular: float}|null Consistent pair, or null to keep the default.
	 */
	private static function resolve_from_prices( \WC_Product $product ): ?array {
		if ( ! self::is_range_collapse_enabled() || ! $product instanceof \WC_Product_Variable ) {
			return null;
		}

		$cheapest = Sale_Pricing::cheapest_variation_prices( $product );

		// No spread between variations: WooCommerce already renders a single,
		// exact price — prefixing it with "From" would misrepresent it.
		if ( null === $cheapest || $cheapest['price'] === $cheapest['max'] ) {
			return null;
		}

		return array(
			'price'   => $cheapest['price'],
			'regular' => $cheapest['regular'],
		);
	}

	/**
	 * Prepend the configured (translatable) starting-price prefix to an amount.
	 *
	 * @param string $amount Trusted WooCommerce currency markup (from wc_price()).
	 * @return string
	 */
	private static function with_prefix( string $amount ): string {
		$prefix = Feature_Settings::get_price_starting_prefix();

		if ( '' === $prefix ) {
			return $amount;
		}

		// Prefix is admin-supplied plain text (escaped); $amount is trusted
		// WooCommerce currency markup. A space separates them regardless of the
		// active currency's own symbol placement.
		return '<span class="aggressive-apparel-price-from-prefix">' . esc_html( $prefix ) . '</span> ' . $amount;
	}
}

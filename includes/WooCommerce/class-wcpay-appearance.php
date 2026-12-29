<?php
/**
 * WooPayments Stripe Elements appearance integration.
 *
 * Clears the colors WooPayments saves in the browser, and enqueues the theme
 * appearance script so Stripe Elements match block checkout form styling.
 *
 * @package Aggressive_Apparel
 * @since 1.16.0
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

use Aggressive_Apparel\Assets\Asset_Loader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooPayments appearance integration.
 *
 * @since 1.16.0
 */
class Wcpay_Appearance {

	/**
	 * Script handle for WooPayments appearance customization.
	 */
	private const WCPAY_APPEARANCE_HANDLE = 'aggressive-apparel-wcpay-appearance';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_head', array( $this, 'print_wcpay_appearance_bootstrap' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_wcpay_appearance' ), 5 );
	}

	/**
	 * Clear WooPayments appearance cache before WooPayments reads localStorage.
	 *
	 * Inline in head so it executes before WooPayments reads localStorage.
	 * WooPayments reuses saved colors, so a shopper who has since switched
	 * between light and dark gets text the color of the page behind it. That
	 * covers checkout and the pay-later line on product and cart pages.
	 *
	 * @return void
	 */
	public function print_wcpay_appearance_bootstrap(): void {
		if ( ! $this->shows_wcpay_elements() ) {
			return;
		}

		echo aggressive_apparel_trusted_html( '<script>(function(){try{Object.keys(localStorage).filter(function(k){return k.indexOf("wcpay_appearance_")===0;}).forEach(function(k){localStorage.removeItem(k);});}catch(e){}})();</script>' ) . "\n";
	}

	/**
	 * Enqueue WooPayments Stripe Elements appearance overrides on checkout.
	 *
	 * Registers the `wcpay_elements_appearance` listener before WooPayments
	 * initializes checkout (priority 5, footer, no defer).
	 *
	 * @return void
	 */
	public function enqueue_wcpay_appearance(): void {
		if ( ! $this->should_enqueue_wcpay_appearance() ) {
			return;
		}

		$src         = 'build/scripts/wcpay-appearance';
		$script_path = AGGRESSIVE_APPAREL_DIR . '/' . $src . '.js';

		if ( ! file_exists( $script_path ) ) {
			return;
		}

		Asset_Loader::enqueue_script( self::WCPAY_APPEARANCE_HANDLE, $src );
	}

	/**
	 * Whether the page can show something WooPayments colors.
	 *
	 * @return bool
	 */
	private function shows_wcpay_elements(): bool {
		return function_exists( 'is_product' )
			&& ( is_product() || is_cart() || is_checkout() );
	}

	/**
	 * Whether the WooPayments appearance script should load.
	 *
	 * @return bool
	 */
	private function should_enqueue_wcpay_appearance(): bool {
		return function_exists( 'is_checkout' ) && is_checkout();
	}
}

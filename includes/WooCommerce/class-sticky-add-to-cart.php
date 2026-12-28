<?php
/**
 * Sticky Add to Cart Class
 *
 * Renders a fixed bar at the bottom of the viewport on single product
 * pages when the main add-to-cart button scrolls out of view. Shows
 * product info, variant selector, and an add-to-cart CTA.
 *
 * @package Aggressive_Apparel
 * @since 1.18.0
 */

declare(strict_types=1);

namespace Aggressive_Apparel\WooCommerce;

use Aggressive_Apparel\Assets\Asset_Loader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sticky Add to Cart
 *
 * @since 1.18.0
 */
class Sticky_Add_To_Cart {

	/**
	 * Initialize hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_sticky_bar' ) );
	}

	/**
	 * Enqueue styles and register Interactivity API script module on product pages.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_product_page() ) {
			return;
		}

		Asset_Loader::enqueue_feature_style(
			'aggressive-apparel-option-pills',
			'build/styles/woocommerce/option-pills'
		);

		Asset_Loader::enqueue_feature_style(
			'aggressive-apparel-sticky-add-to-cart',
			'build/styles/woocommerce/sticky-add-to-cart',
			array( 'aggressive-apparel-option-pills' )
		);

		Asset_Loader::enqueue_interactivity_module(
			'@aggressive-apparel/sticky-add-to-cart',
			'build/interactivity/sticky-add-to-cart',
			array(
				'@aggressive-apparel/scroll-lock',
				'@aggressive-apparel/helpers',
				'@aggressive-apparel/use-overlay',
			)
		);
	}

	/**
	 * Render the sticky add-to-cart bar in the footer.
	 *
	 * @return void
	 */
	public function render_sticky_bar(): void {
		if ( ! $this->is_product_page() ) {
			return;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return;
		}

		$product_data = $this->get_product_data( $product );

		// Resolve the default product image for the drawer.
		$drawer_image_id  = $product->get_image_id();
		$drawer_image_src = $drawer_image_id
			? (string) wp_get_attachment_image_url( (int) $drawer_image_id, 'woocommerce_gallery_thumbnail' )
			: (string) wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );

		wp_interactivity_state(
			'aggressive-apparel/sticky-add-to-cart',
			array(
				'productId'              => $product->get_id(),
				'productType'            => $product->get_type(),
				'isInStock'              => $product->is_in_stock(),
				'isVisible'              => false,
				'isAdding'               => false,
				'isSuccess'              => false,
				'hasError'               => false,
				'displayPrice'           => $product_data['price_html'],
				'originalPrice'          => $product_data['price_html'],
				'regularPrice'           => $product_data['regular_price_html'],
				'originalRegularPrice'   => $product_data['regular_price_html'],
				'savingsText'            => $product_data['savings_text'],
				'originalSavingsText'    => $product_data['savings_text'],
				'cartApiUrl'             => esc_url_raw( rest_url( 'wc/store/v1/cart/add-item' ) ),
				'nonce'                  => wp_create_nonce( 'wc_store_api' ),
				'variations'             => $product_data['variations'],
				'attributes'             => $product_data['attributes'],
				'selectedAttrs'          => $product_data['default_attrs'],
				'matchedVariationId'     => 0,
				'quantity'               => 1,
				'isDrawerOpen'           => false,
				'drawerView'             => 'selection',
				'announcement'           => '',
				'cartUrl'                => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '/cart/',
				'checkoutUrl'            => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '/checkout/',
				'isBuyingNow'            => false,
				'drawerImage'            => $drawer_image_src,
				'drawerImageAlt'         => $product->get_name(),
				'originalDrawerImage'    => $drawer_image_src,
				'originalDrawerImageAlt' => $product->get_name(),
				'i18n'                   => array(
					'addToCartText'          => Feature_Settings::get_simple_product_button_text(),
					'outOfStockButtonText'   => Feature_Settings::get_out_of_stock_button_text(),
					'variableButtonText'     => Feature_Settings::get_variable_product_button_text(),
					'buyNowText'             => Feature_Settings::get_buy_now_button_text(),
					'redirectingText'        => __( 'Redirecting…', 'aggressive-apparel' ),
					'viewCartText'           => Feature_Settings::get_view_cart_button_text(),
					'continueShoppingText'   => Feature_Settings::get_continue_shopping_button_text(),
					'addedToCartMessage'     => __( 'Added to your cart', 'aggressive-apparel' ),
					'addedSuccessAnnounce'   => __( 'Added to cart', 'aggressive-apparel' ),
					'addToCartErrorAnnounce' => __( 'Couldn’t add this to your cart. Try again.', 'aggressive-apparel' ),
					'unavailableLabel'       => __( 'Unavailable', 'aggressive-apparel' ),
				),
			),
		);

		$thumbnail = $product->get_image(
			'woocommerce_gallery_thumbnail',
			array(
				'class'   => 'aa-sticky-cart__image',
				'loading' => 'lazy',
				'alt'     => '',
			)
		);

		$sticky_cart_classes = array( 'aa-sticky-cart' );
		if ( $product->is_type( 'variable' ) ) {
			$sticky_cart_classes[] = 'aa-sticky-cart--variable';
		} elseif ( $product->is_in_stock() ) {
			$sticky_cart_classes[] = 'aa-sticky-cart--dual-action';
		}
		?>

		<div
			class="<?php echo esc_attr( implode( ' ', $sticky_cart_classes ) ); ?>"
			data-wp-interactive="aggressive-apparel/sticky-add-to-cart"
			data-wp-init="callbacks.init"
			data-wp-class--is-visible="state.isVisible"
			aria-hidden="true"
			data-wp-bind--aria-hidden="state.ariaHidden"
			inert
			data-wp-bind--inert="!state.isVisible"
		>
			<div class="aa-sticky-cart__inner">
				<div class="aa-sticky-cart__product">
					<?php echo aggressive_apparel_trusted_html( $thumbnail ); ?>
					<div class="aa-sticky-cart__info">
						<span class="aa-sticky-cart__title"><?php echo esc_html( $product->get_name() ); ?></span>
						<span class="aa-sticky-cart__price">
							<del
								class="aa-sticky-cart__price-regular"
								data-wp-text="state.regularPrice"
								data-wp-bind--hidden="!state.isOnSale"
								<?php echo $product_data['regular_price_html'] === $product_data['price_html'] ? 'hidden' : ''; ?>
							><?php echo esc_html( $product_data['regular_price_html'] ); ?></del>
							<ins class="aa-sticky-cart__price-current" data-wp-text="state.displayPrice"><?php echo esc_html( $product_data['price_html'] ); ?></ins>
							<span
								class="aggressive-apparel-price-save"
								data-wp-text="state.savingsText"
								data-wp-bind--hidden="!state.savingsText"
								<?php echo '' === $product_data['savings_text'] ? 'hidden' : ''; ?>
							><?php echo esc_html( $product_data['savings_text'] ); ?></span>
						</span>
					</div>
				</div>

				<div class="aa-sticky-cart__actions">
					<div
						class="aa-sticky-cart__quantity"
						data-wp-bind--hidden="state.isVariable"
						<?php echo $product->is_type( 'variable' ) ? 'hidden' : ''; ?>
					>
						<button
							type="button"
							class="aa-sticky-cart__qty-btn aa-stepper-button"
							data-wp-on--click="actions.decrementQty"
							aria-label="<?php esc_attr_e( 'Decrease quantity', 'aggressive-apparel' ); ?>"
						>&minus;</button>
						<input
							type="number"
							class="aa-sticky-cart__qty-input"
							min="1"
							value="1"
							data-wp-bind--value="state.quantity"
							data-wp-on--change="actions.setQuantity"
							aria-label="<?php esc_attr_e( 'Quantity', 'aggressive-apparel' ); ?>"
						/>
						<button
							type="button"
							class="aa-sticky-cart__qty-btn aa-stepper-button"
							data-wp-on--click="actions.incrementQty"
							aria-label="<?php esc_attr_e( 'Increase quantity', 'aggressive-apparel' ); ?>"
						>&plus;</button>
					</div>

					<button
						type="button"
						class="aa-sticky-cart__button aggressive-apparel-button aggressive-apparel-button--outline aggressive-apparel-button--sm wp-element-button"
						data-wp-on--click="actions.addToCart"
						data-wp-class--is-loading="state.isAdding"
						data-wp-class--is-success="state.isSuccess"
						data-wp-bind--disabled="state.isAddDisabled"
						<?php if ( ! $product->is_in_stock() ) : ?>
							disabled
						<?php endif; ?>
					>
						<span class="aa-sticky-cart__button-text" data-wp-text="state.buttonText">
							<?php
							if ( ! $product->is_in_stock() ) {
								echo esc_html( Feature_Settings::get_out_of_stock_button_text() );
							} elseif ( $product->is_type( 'variable' ) ) {
								echo esc_html( Feature_Settings::get_variable_product_button_text() );
							} else {
								echo esc_html( Feature_Settings::get_simple_product_button_text() );
							}
							?>
						</span>
					</button>

					<?php if ( $product->is_in_stock() ) : ?>
					<button
						type="button"
						class="aa-sticky-cart__buy-now aggressive-apparel-button aggressive-apparel-button--primary aggressive-apparel-button--sm wp-element-button"
						data-wp-on--click="actions.buyNow"
						data-wp-class--is-loading="state.isBuyingNow"
						data-wp-bind--disabled="state.isAddDisabled"
						data-wp-bind--hidden="state.isVariable"
						<?php echo $product->is_type( 'variable' ) ? 'hidden' : ''; ?>
					>
						<span data-wp-text="state.buyNowLabel">
							<?php echo esc_html( Feature_Settings::get_buy_now_button_text() ); ?>
						</span>
					</button>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php if ( $product->is_type( 'variable' ) && ! empty( $product_data['attributes'] ) ) : ?>
			<div
				class="aggressive-apparel-overlay aggressive-apparel-overlay--drawer-bottom aa-sticky-cart__drawer"
				data-wp-interactive="aggressive-apparel/sticky-add-to-cart"
				hidden
				role="dialog"
				aria-modal="true"
				aria-label="<?php esc_attr_e( 'Select product options', 'aggressive-apparel' ); ?>"
			>
				<div class="aggressive-apparel-overlay__backdrop aa-sticky-cart__drawer-backdrop" data-wp-on--click="actions.closeDrawer"></div>
				<div class="aggressive-apparel-panel aggressive-apparel-panel--drawer-bottom aa-sticky-cart__drawer-panel">
					<div class="aa-sticky-cart__drawer-header" data-wp-bind--hidden="state.hideDrawerHeader">
						<img
							class="aa-sticky-cart__drawer-image"
							src="<?php echo esc_url( $drawer_image_src ); ?>"
							alt="<?php echo esc_attr( $product->get_name() ); ?>"
							width="100"
							height="100"
							loading="lazy"
							data-wp-bind--src="state.drawerImage"
							data-wp-bind--alt="state.drawerImageAlt"
						/>
						<div class="aa-sticky-cart__drawer-info">
							<span class="aa-sticky-cart__drawer-title"><?php echo esc_html( $product->get_name() ); ?></span>
							<span class="aa-sticky-cart__drawer-price">
								<del
									class="aa-sticky-cart__price-regular"
									data-wp-text="state.regularPrice"
									data-wp-bind--hidden="!state.isOnSale"
									<?php echo $product_data['regular_price_html'] === $product_data['price_html'] ? 'hidden' : ''; ?>
								><?php echo esc_html( $product_data['regular_price_html'] ); ?></del>
								<ins class="aa-sticky-cart__price-current" data-wp-text="state.displayPrice"><?php echo esc_html( $product_data['price_html'] ); ?></ins>
								<span
									class="aggressive-apparel-price-save"
									data-wp-text="state.savingsText"
									data-wp-bind--hidden="!state.savingsText"
									<?php echo '' === $product_data['savings_text'] ? 'hidden' : ''; ?>
								><?php echo esc_html( $product_data['savings_text'] ); ?></span>
							</span>
						</div>
						<button
							type="button"
							class="aa-sticky-cart__drawer-close aa-icon-button aa-icon-button--only aa-icon-button--square"
							data-wp-on--click="actions.closeDrawer"
							aria-label="<?php esc_attr_e( 'Close', 'aggressive-apparel' ); ?>"
						>
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
								<line x1="18" y1="6" x2="6" y2="18" />
								<line x1="6" y1="6" x2="18" y2="18" />
							</svg>
						</button>
					</div>

					<!-- Selection view (options + add to cart). -->
					<div
						class="aa-sticky-cart__drawer-selection"
						data-wp-bind--hidden="state.hideDrawerSelection"
					>
						<div class="aa-sticky-cart__drawer-body">
							<?php foreach ( $product_data['attributes'] as $attr ) : ?>
								<div class="aa-sticky-cart__drawer-attribute">
									<span class="aa-sticky-cart__drawer-attribute-label"><?php echo esc_html( $attr['label'] ); ?></span>
									<div class="aa-sticky-cart__drawer-options<?php echo $attr['is_color'] ? ' is-color-attribute' : ''; ?>" role="group" aria-label="<?php echo esc_attr( $attr['label'] ); ?>">
										<?php foreach ( $attr['options'] as $option ) : ?>
											<?php if ( $attr['is_color'] && ! empty( $attr['swatch_data'][ $option ] ) ) : ?>
												<?php
												$swatch       = $attr['swatch_data'][ $option ];
												$swatch_name  = $swatch['name'];
												$is_pattern   = 'pattern' === ( $swatch['type'] ?? 'solid' );
												$swatch_style = $is_pattern
													? 'background-image: url(' . esc_url( $swatch['value'] ) . '); background-size: cover; background-position: center;'
													: 'background-color: ' . esc_attr( $swatch['value'] ) . ';';
												?>
												<button
													type="button"
													class="aa-sticky-cart__drawer-option is-color-swatch aa-choice-pill"
													data-wp-on--click="actions.selectDrawerOption"
													data-attribute="<?php echo esc_attr( $attr['name'] ); ?>"
													data-value="<?php echo esc_attr( $option ); ?>"
													style="<?php echo esc_attr( $swatch_style ); ?>"
													title="<?php echo esc_attr( $swatch_name ); ?>"
													aria-label="<?php echo esc_attr( $swatch_name ); ?>"
													aria-pressed="false"
												>
													<span class="screen-reader-text"><?php echo esc_html( $swatch_name ); ?></span>
												</button>
											<?php else : ?>
												<button
													type="button"
													class="aa-sticky-cart__drawer-option aa-choice-pill"
													data-wp-on--click="actions.selectDrawerOption"
													data-attribute="<?php echo esc_attr( $attr['name'] ); ?>"
													data-value="<?php echo esc_attr( $option ); ?>"
													aria-pressed="false"
												>
													<span class="aa-sticky-cart__drawer-option-check" aria-hidden="true">
														<svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
															<polyline points="2.5 6.5 5 9 9.5 3.5" />
														</svg>
													</span>
													<span class="aa-sticky-cart__drawer-option-name"><?php echo esc_html( $attr['labels'][ $option ] ?? $option ); ?></span>
												</button>
											<?php endif; ?>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>

						<div class="aa-sticky-cart__drawer-footer">
							<div class="aa-sticky-cart__quantity">
								<button
									type="button"
									class="aa-sticky-cart__qty-btn aa-stepper-button"
									data-wp-on--click="actions.decrementQty"
									aria-label="<?php esc_attr_e( 'Decrease quantity', 'aggressive-apparel' ); ?>"
								>&minus;</button>
								<input
									type="number"
									class="aa-sticky-cart__qty-input"
									min="1"
									value="1"
									data-wp-bind--value="state.quantity"
									data-wp-on--change="actions.setQuantity"
									aria-label="<?php esc_attr_e( 'Quantity', 'aggressive-apparel' ); ?>"
								/>
								<button
									type="button"
									class="aa-sticky-cart__qty-btn aa-stepper-button"
									data-wp-on--click="actions.incrementQty"
									aria-label="<?php esc_attr_e( 'Increase quantity', 'aggressive-apparel' ); ?>"
								>&plus;</button>
							</div>
							<button
								type="button"
								class="aa-sticky-cart__drawer-add aggressive-apparel-button aggressive-apparel-button--outline aggressive-apparel-button--sm wp-element-button"
								data-wp-on--click="actions.addToCart"
								data-wp-bind--disabled="state.isDrawerAddDisabled"
								data-wp-class--is-loading="state.isAdding"
								data-wp-class--is-success="state.isSuccess"
							>
								<span data-wp-text="state.drawerButtonText">
									<?php echo esc_html( Feature_Settings::get_simple_product_button_text() ); ?>
								</span>
							</button>
							<button
								type="button"
								class="aa-sticky-cart__drawer-buy-now aggressive-apparel-button aggressive-apparel-button--primary aggressive-apparel-button--sm wp-element-button"
								data-wp-on--click="actions.buyNow"
								data-wp-bind--disabled="state.isDrawerAddDisabled"
								data-wp-class--is-loading="state.isBuyingNow"
							>
								<span data-wp-text="state.buyNowLabel">
									<?php echo esc_html( Feature_Settings::get_buy_now_button_text() ); ?>
								</span>
							</button>
						</div>
					</div>

					<!-- Success view (shown after add to cart). -->
					<div
						class="aa-sticky-cart__drawer-success"
						data-wp-bind--hidden="state.hideDrawerSuccess"
						hidden
					>
						<div class="aa-sticky-cart__drawer-success-icon" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
								<polyline points="4 12 10 18 20 6" />
							</svg>
						</div>
						<p class="aa-sticky-cart__drawer-success-message">
							<span data-wp-text="state.addedToCartMessage"><?php esc_html_e( 'Added to your cart', 'aggressive-apparel' ); ?></span>
						</p>
						<div class="aa-sticky-cart__drawer-success-product">
							<img
								class="aa-sticky-cart__drawer-success-image"
								src="<?php echo esc_url( $drawer_image_src ); ?>"
								alt="<?php echo esc_attr( $product->get_name() ); ?>"
								width="72"
								height="72"
								loading="lazy"
								data-wp-bind--src="state.drawerImage"
								data-wp-bind--alt="state.drawerImageAlt"
							/>
							<div class="aa-sticky-cart__drawer-success-info">
								<span class="aa-sticky-cart__drawer-success-title"><?php echo esc_html( $product->get_name() ); ?></span>
								<span class="aa-sticky-cart__drawer-success-price">
									<del
										class="aa-sticky-cart__price-regular"
										data-wp-text="state.regularPrice"
										data-wp-bind--hidden="!state.isOnSale"
										<?php echo $product_data['regular_price_html'] === $product_data['price_html'] ? 'hidden' : ''; ?>
									><?php echo esc_html( $product_data['regular_price_html'] ); ?></del>
									<ins class="aa-sticky-cart__price-current" data-wp-text="state.displayPrice"><?php echo esc_html( $product_data['price_html'] ); ?></ins>
								</span>
							</div>
						</div>
						<div class="aa-sticky-cart__drawer-success-actions">
							<button
								type="button"
								class="aa-sticky-cart__drawer-success-btn aa-sticky-cart__drawer-success-btn--continue aggressive-apparel-button aggressive-apparel-button--outline aggressive-apparel-button--sm wp-element-button"
								data-wp-on--click="actions.continueShopping"
								data-wp-text="state.continueShoppingLabel"
							><?php echo esc_html( Feature_Settings::get_continue_shopping_button_text() ); ?></button>
							<a
								class="aa-sticky-cart__drawer-success-btn aa-sticky-cart__drawer-success-btn--cart aggressive-apparel-button aggressive-apparel-button--primary aggressive-apparel-button--sm wp-element-button"
								data-wp-bind--href="state.cartUrl"
								href="<?php echo esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '/cart/' ); ?>"
								data-wp-text="state.viewCartLabel"
							><?php echo esc_html( Feature_Settings::get_view_cart_button_text() ); ?></a>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<div
			class="aa-sticky-cart__announcer"
			data-wp-interactive="aggressive-apparel/sticky-add-to-cart"
			role="status"
			aria-live="polite"
			aria-atomic="true"
			data-wp-text="state.announcement"
		></div>
		<?php
	}

	/**
	 * Extract product data for the sticky bar.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array{price_html: string, regular_price_html: string, savings_text: string, variations: array, attributes: array, default_attrs: array}
	 */
	private function get_product_data( \WC_Product $product ): array {
		$data = array(
			'price_html'         => self::format_plain_price( $product ),
			'regular_price_html' => self::format_plain_price( $product, true ),
			'savings_text'       => Price_Display::savings_text( $product ),
			'variations'         => array(),
			'attributes'         => array(),
			'default_attrs'      => array(),
		);

		if ( ! $product->is_type( 'variable' ) ) {
			return $data;
		}

		/**
		 * Variable product cast.
		 *
		 * @var \WC_Product_Variable $product
		 */
		$available_variations = $product->get_available_variations( 'objects' );

		/**
		 * Available product variations.
		 *
		 * @var \WC_Product_Variation[] $available_variations
		 */
		foreach ( $available_variations as $variation ) {
			$image_id  = $variation->get_image_id();
			$image_src = '';
			$image_alt = '';
			if ( $image_id ) {
				$src = wp_get_attachment_image_url( (int) $image_id, 'woocommerce_gallery_thumbnail' );
				if ( $src ) {
					$image_src = $src;
					$image_alt = (string) get_post_meta( (int) $image_id, '_wp_attachment_image_alt', true );
				}
			}

			$data['variations'][] = array(
				'id'           => $variation->get_id(),
				'attributes'   => $variation->get_variation_attributes(),
				'price'        => self::format_plain_price( $variation ),
				'regularPrice' => self::format_plain_price( $variation, true ),
				'savings'      => Price_Display::savings_text( $variation ),
				'in_stock'     => $variation->is_in_stock(),
				'image'        => $image_src,
				'imageAlt'     => ! empty( $image_alt ) ? $image_alt : $product->get_name(),
			);
		}

		// Load color swatch data — same approach as Quick_View::get_color_swatch_data().
		$color_swatch_data = $this->get_color_swatch_data();

		foreach ( $product->get_variation_attributes() as $attribute_name => $options ) {
			$taxonomy = str_replace( 'attribute_', '', $attribute_name );
			$label    = wc_attribute_label( $taxonomy, $product );
			$is_color = $this->is_color_attribute( $taxonomy );

			// Sort size options in logical apparel order (XS → S → M → … → 7XL).
			if ( Size_Option_Sorter::is_size_attribute( $taxonomy ) ) {
				usort(
					$options,
					static fn( string $a, string $b ): int =>
						Size_Option_Sorter::compare( (string) $a, (string) $b )
				);
			}

			$swatch_data = array();
			if ( $is_color && ! empty( $color_swatch_data ) ) {
				foreach ( $options as $option_slug ) {
					if ( isset( $color_swatch_data[ $option_slug ] ) ) {
						$swatch_data[ $option_slug ] = $color_swatch_data[ $option_slug ];
					}
				}
			}

			// Taxonomy options are slugs ("12%e2%80%b3"); shoppers read the term's name.
			$labels = taxonomy_exists( $taxonomy )
				? wp_list_pluck( wc_get_product_terms( $product->get_id(), $taxonomy, array( 'fields' => 'all' ) ), 'name', 'slug' )
				: array();

			$data['attributes'][] = array(
				'name'        => $attribute_name,
				'label'       => $label,
				'options'     => array_values( $options ),
				'labels'      => $labels,
				'is_color'    => $is_color,
				'swatch_data' => $swatch_data,
			);
		}

		$data['default_attrs'] = $product->get_default_attributes();

		return $data;
	}

	/**
	 * Get color swatch data for all color terms.
	 *
	 * @return array<string, array{value: string, type: string, name: string}>
	 */
	private function get_color_swatch_data(): array {
		return Color_Data_Manager::get_safe_swatch_data();
	}

	/**
	 * Check if a taxonomy slug is a color attribute.
	 *
	 * @param string $taxonomy Taxonomy slug (e.g. 'pa_color').
	 * @return bool
	 */
	private function is_color_attribute( string $taxonomy ): bool {
		return Color_Data_Manager::is_color_attribute( $taxonomy );
	}

	/**
	 * Format a product's price as a clean plain-text string.
	 *
	 * WooCommerce's get_price_html() includes screen-reader text that
	 * produces garbled output after wp_strip_all_tags(). This method
	 * builds a clean price from the numeric value via wc_price().
	 *
	 * For variable products, returns a "min – max" range — unless Smart Price
	 * Display is collapsing ranges, in which case the shared "From $X" starting
	 * price is used so the sticky bar matches every other surface. Either way
	 * the exact variation price replaces this once the shopper selects options.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $regular When true, return the regular (pre-sale) price.
	 * @return string Plain-text price (e.g. "$12.00" or "$12.00 – $15.00").
	 */
	private static function format_plain_price( \WC_Product $product, bool $regular = false ): string {
		if ( $product instanceof \WC_Product_Variable ) {
			$from = Price_Display::from_price_text( $product, $regular );
			if ( null !== $from ) {
				return $from;
			}

			$prices = $product->get_variation_prices( true );
			$key    = $regular ? 'regular_price' : 'price';
			$active = $prices[ $key ] ?? array();

			if ( empty( $active ) ) {
				return '';
			}

			$min = min( $active );
			$max = max( $active );

			$formatted = $min === $max
				? wc_price( (float) $min )
				: wc_price( (float) $min ) . ' – ' . wc_price( (float) $max );

			return html_entity_decode( wp_strip_all_tags( $formatted ), ENT_QUOTES, 'UTF-8' );
		}

		$price = $regular ? $product->get_regular_price() : $product->get_price();

		if ( '' === $price ) {
			return '';
		}

		return html_entity_decode( wp_strip_all_tags( wc_price( (float) $price ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Check if the current page is a single product page.
	 *
	 * @return bool
	 */
	private function is_product_page(): bool {
		return Product_Context::is_single_product();
	}
}

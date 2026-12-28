import { test, expect } from '@playwright/test';
import {
	createVariationAvailabilityFixture,
	deleteVariationAvailabilityFixture,
	type VariationFixture,
} from './variation-availability-fixtures';

/**
 * The purchase path a shopper walks, through the page's own controls: pick a
 * variation, add it to the cart, and carry it to checkout.
 *
 * Fixture: Red $12 (in stock), Blue $15 (in stock), Green $14 (out of stock).
 */

let fixture: VariationFixture | undefined;

test.use( { storageState: { cookies: [], origins: [] } } );

test.beforeAll( () => {
	fixture = createVariationAvailabilityFixture();
} );

test.afterAll( () => {
	if ( fixture ) {
		deleteVariationAvailabilityFixture( fixture );
	}
} );

test( 'a chosen variation reaches the cart and checkout at its price', async ( {
	page,
} ) => {
	await page.goto( fixture!.permalink );

	const form = page.locator( '.wp-block-add-to-cart-with-options' ).first();
	await form
		.locator( '.aggressive-apparel-color-chip[value="blue"]' )
		.first()
		.click();

	const added = page.waitForResponse(
		( response ) =>
			response.request().method() === 'POST' &&
			/\/wc\/store\/v1\/(batch|cart\/add-item)/.test( response.url() )
	);
	await form.getByRole( 'button', { name: /add to cart/i } ).click();
	expect( ( await added ).status() ).toBeLessThan( 300 );

	await page.goto( '/cart/' );
	const line = page.locator( '.wc-block-cart-items__row' );
	await expect( line ).toHaveCount( 1 );
	await expect( line ).toContainText( 'E2E Variation Availability' );
	await expect( line ).toContainText( 'Blue' );
	await expect( line ).toContainText( '15.00' );

	await page.getByRole( 'link', { name: /proceed to checkout/i } ).click();
	await expect( page ).toHaveURL( /\/checkout\/?/ );
	const summary = page.locator( '.wc-block-components-order-summary' );
	await expect( summary ).toContainText( 'E2E Variation Availability' );
	await expect( summary ).toContainText( '15.00' );
} );

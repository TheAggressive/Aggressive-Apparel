/**
 * Colors handed to payment widgets are always rgb().
 *
 * @package Aggressive_Apparel
 */

import { parseRgb, toOpaqueRgb } from '../computed-color';

describe( 'toOpaqueRgb', () => {
	it( 'converts a browser color-mix() result to rgb()', () => {
		expect( toOpaqueRgb( 'color(srgb 1 0.5 0)', 'rgb(0, 0, 0)' ) ).toBe(
			'rgb(255, 128, 0)'
		);
	} );

	it( 'flattens a translucent blend onto the background', () => {
		expect(
			toOpaqueRgb( 'color(srgb 0 0 0 / 0.5)', 'rgb(200, 100, 50)' )
		).toBe( 'rgb(100, 50, 25)' );
	} );

	it( 'flattens rgba() in either syntax', () => {
		expect(
			toOpaqueRgb( 'rgba(255, 255, 255, 0.5)', 'rgb(0, 0, 0)' )
		).toBe( 'rgb(128, 128, 128)' );
		expect( toOpaqueRgb( 'rgb(255 255 255 / 0.5)', 'rgb(0 0 0)' ) ).toBe(
			'rgb(128, 128, 128)'
		);
	} );

	it( 'leaves a format it cannot read unchanged', () => {
		expect( parseRgb( 'oklch(0.5 0 0)' ) ).toBeNull();
		expect( toOpaqueRgb( 'oklch(0.5 0 0)', 'rgb(0, 0, 0)' ) ).toBe(
			'oklch(0.5 0 0)'
		);
	} );
} );

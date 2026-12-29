/**
 * WCAG 2.x contrast for the theme's `rgb()` color tokens.
 *
 * theme.json authors every color as `rgb(R G B)`, the one form WordPress's color
 * picker and payment widgets can all read. These helpers return the WCAG
 * relative-luminance contrast ratio, so token contracts can be asserted against
 * the source of truth instead of a rendered page.
 *
 * @package Aggressive_Apparel
 */

const RGB = /^rgb\(\s*(\d{1,3})\s+(\d{1,3})\s+(\d{1,3})\s*\)$/;

/**
 * WCAG relative luminance of an opaque `rgb()` color.
 *
 * @param value CSS color string.
 */
export function relativeLuminance( value: string ): number {
	const match = value.trim().match( RGB );
	if ( ! match ) {
		throw new Error( `Not an rgb() color: ${ value }` );
	}
	const [ red, green, blue ] = match.slice( 1 ).map( ( channel ) => {
		const c = Number( channel ) / 255;
		return c <= 0.04045 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
	} );

	return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

/**
 * WCAG contrast ratio between two `rgb()` colors (1–21).
 *
 * @param first  CSS color string.
 * @param second CSS color string.
 */
export function contrastRatio( first: string, second: string ): number {
	const [ high, low ] = [
		relativeLuminance( first ),
		relativeLuminance( second ),
	].sort( ( x, y ) => y - x );
	return ( high + 0.05 ) / ( low + 0.05 );
}

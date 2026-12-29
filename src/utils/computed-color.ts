/**
 * Turn a computed CSS color into the rgb() form payment widgets can read.
 *
 * Browsers report a color-mix() as `color(srgb r g b / a)`, never as rgb(),
 * even when it mixes in srgb.
 *
 * @package Aggressive_Apparel
 */

export interface Rgba {
	r: number;
	g: number;
	b: number;
	a: number;
}

const RGB =
	/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:\s*[,/]\s*([\d.]+))?\s*\)$/;
const SRGB =
	/^color\(\s*srgb\s+([\d.e+-]+)\s+([\d.e+-]+)\s+([\d.e+-]+)(?:\s*\/\s*([\d.]+))?\s*\)$/;

/**
 * Parse an rgb(), rgba() or color(srgb) string.
 *
 * @param color Computed color string.
 * @return Channels in 0–255 with alpha in 0–1, or null for any other format.
 */
export function parseRgb( color: string ): Rgba | null {
	const value = color.trim();
	const rgb = value.match( RGB );
	const match = rgb ?? value.match( SRGB );
	if ( ! match ) {
		return null;
	}

	// color(srgb) channels run 0–1 and may fall just outside it.
	const channel = ( raw: string ) =>
		rgb
			? Number( raw )
			: Math.min( 255, Math.max( 0, Number( raw ) * 255 ) );

	return {
		r: channel( match[ 1 ] ),
		g: channel( match[ 2 ] ),
		b: channel( match[ 3 ] ),
		a: match[ 4 ] === undefined ? 1 : Number( match[ 4 ] ),
	};
}

/**
 * Composite a color over a background and return an opaque rgb().
 *
 * @param color      Computed foreground color.
 * @param background Computed color behind it.
 * @return Opaque rgb(), or the color unchanged when it cannot be parsed.
 */
export function toOpaqueRgb( color: string, background: string ): string {
	const fg = parseRgb( color );
	if ( ! fg ) {
		return color;
	}

	const bg = fg.a < 1 ? parseRgb( background ) : null;
	const over = ( top: number, bottom: number ) =>
		Math.round( bg ? top * fg.a + bottom * ( 1 - fg.a ) : top );

	return `rgb(${ over( fg.r, bg?.r ?? 0 ) }, ${ over(
		fg.g,
		bg?.g ?? 0
	) }, ${ over( fg.b, bg?.b ?? 0 ) })`;
}

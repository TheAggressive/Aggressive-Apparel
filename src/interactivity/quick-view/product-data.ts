/**
 * Quick View — pure Store API → view-model transforms.
 *
 * Extracted from quick-view.ts. Every function here is pure (inputs → output,
 * no store/DOM access), so it's unit-testable in isolation and keeps the store
 * entry under the file-length cap.
 *
 * @package Aggressive_Apparel
 */

import { productSavingsText } from '../../utils/product-extensions';
import { stripTags } from '@aggressive-apparel/helpers';
import type {
	ColorSwatchEntry,
	GalleryImage,
	ResolvedAttribute,
	ResolvedOption,
	ResolvedVariation,
	StoreApiAttribute,
	StoreApiImage,
	StoreApiProduct,
	StoreApiTerm,
	StoreApiVariation,
	StoreApiVariationAttribute,
} from './types';

/**
 * Whether an attribute slug represents the canonical color taxonomy.
 */
export function isColorSlug( slug: string ): boolean {
	return ( slug || '' ).toLowerCase() === 'pa_color';
}

/**
 * Pick the best description from a Store API product.
 */
export function pickDescription( product: StoreApiProduct ): string {
	const short = stripTags( product.short_description );
	if ( short.length > 30 ) {
		return short;
	}
	const full = stripTags( product.description );
	if ( ! full ) {
		return short;
	}
	if ( full.length <= 200 ) {
		return full;
	}
	const truncated = full.substring( 0, 200 );
	const lastSpace = truncated.lastIndexOf( ' ' );
	return (
		( lastSpace > 120 ? truncated.substring( 0, lastSpace ) : truncated ) +
		'…'
	);
}

/**
 * Build gallery images array from Store API product. A photo listed twice
 * (the main image repeated in the gallery) is shown once: the dots and
 * "Image n of m" count photos, and one image must never light two dots.
 */
export function buildGalleryImages( product: StoreApiProduct ): GalleryImage[] {
	if ( ! product.images || product.images.length === 0 ) {
		return [];
	}
	const seen = new Set< string >();
	return product.images
		.filter( ( img: StoreApiImage ) => {
			const key = img.id ? `id:${ img.id }` : `src:${ img.src }`;
			if ( seen.has( key ) ) {
				return false;
			}
			seen.add( key );
			return true;
		} )
		.map( ( img: StoreApiImage, index: number ) => ( {
			id: img.id || index,
			src: img.src,
			alt: stripTags( img.alt || product.name ),
			thumbnail: img.thumbnail || img.src,
		} ) );
}

/**
 * Calculate sale percentage from prices.
 */
export function calculateSalePercentage(
	regularPrice: number,
	salePrice: number
): number {
	if ( ! regularPrice || ! salePrice || regularPrice <= salePrice ) {
		return 0;
	}
	return Math.round( ( ( regularPrice - salePrice ) / regularPrice ) * 100 );
}

/** The token merchant sale wording uses for the discount number. */
export const PERCENT_TOKEN = '{percent}';

/**
 * Resolve merchant-authored sale wording against a discount — the client
 * twin of PHP `Sale_Pricing::format_text()`, so Quick View's badge reads
 * the same as the product card's.
 *
 * Wording without the token is static ("Now on Sale") and returned as is;
 * `fallback` is used only when the wording asks for a number the product
 * can't supply.
 *
 * @param template Wording, optionally containing `{percent}`.
 * @param fallback Wording used when the token can't be resolved.
 * @param percent  Whole-number discount, or 0 when uncomputable.
 * @return The resolved wording.
 */
export function formatSaleText(
	template: string,
	fallback: string,
	percent: number
): string {
	if ( ! template.includes( PERCENT_TOKEN ) ) {
		return template;
	}

	if ( ! ( percent > 0 ) ) {
		return fallback;
	}

	return template.split( PERCENT_TOKEN ).join( String( percent ) );
}

/**
 * Return a numeric rank for an apparel size string.
 * Handles: XS, S, M, L, XL, and multiplied variants like 2XS, XXL, 3XL, 7XL.
 * Unknown sizes get Infinity so they sort to the end.
 * Mirrors Size_Option_Sorter::size_rank(); size-order.json tests both.
 */
export function sizeRank( size: string ): number {
	// XXS, XXL, XXXL … are 2XS, 2XL, 3XL spelled out.
	const s = size
		.trim()
		.toUpperCase()
		.replace(
			/^(X{2,})([SL])$/,
			( _, xs: string, end: string ) => `${ xs.length }X${ end }`
		);

	// Multiplied small: 2XS, 3XS, etc. — smaller means lower rank.
	// 3XS < 2XS < XS, so we invert: rank = -(multiplier).
	const xsMatch = s.match( /^(\d+)XS$/ );
	if ( xsMatch ) return -parseInt( xsMatch[ 1 ], 10 );

	const bases: Record< string, number > = { XS: 1, S: 2, M: 3, L: 4, XL: 5 };
	if ( bases[ s ] !== undefined ) return bases[ s ];

	// Multiplied large: 2XL, 3XL, 4XL, … 7XL.
	const xlMatch = s.match( /^(\d+)XL$/ );
	if ( xlMatch ) return 5 + parseInt( xlMatch[ 1 ], 10 );

	// Numeric sizes (e.g., shoe sizes): parse directly.
	const num = parseFloat( s );
	if ( ! isNaN( num ) ) return 100 + num;

	return Infinity;
}

/**
 * Check if an attribute is a size attribute.
 */
export function isSizeAttr( slug: string, name: string ): boolean {
	const s = ( slug || '' ).toLowerCase();
	const n = ( name || '' ).toLowerCase();
	return s === 'pa_size' || s === 'size' || n === 'size';
}

/**
 * Build attribute data from a Store API product for template rendering.
 */
export function buildAttributes(
	product: StoreApiProduct,
	colorSwatchData: Record< string, ColorSwatchEntry >,
	variations?: StoreApiVariation[]
): ResolvedAttribute[] {
	if ( ! product.attributes || product.attributes.length === 0 ) {
		return [];
	}

	// Build a mapping from term values to the attribute keys that
	// variations actually use (e.g. "red" → "pa_color"). This lets us
	// resolve the correct slug when product-level attr.taxonomy is empty.
	const varKeyByValue: Record< string, string > = {};
	const rawVariations = variations || product.variations || [];
	if ( rawVariations.length > 0 ) {
		for ( const v of rawVariations ) {
			for ( const va of v.attributes || [] ) {
				const key = va.attribute || va.name || '';
				if ( va.value && key ) {
					varKeyByValue[ va.value.toLowerCase() ] = key;
				}
			}
		}
	}

	// Helper: get all candidate names for a term — slug, name, and the
	// display name from our Color_Data_Manager swatch data.
	const termCandidates = ( term: StoreApiTerm ): string[] => {
		const candidates: string[] = [];
		if ( term.slug ) candidates.push( term.slug.toLowerCase() );
		if ( term.name ) candidates.push( term.name.toLowerCase() );
		// Swatch data may have the real display name when slug/name are IDs.
		if ( colorSwatchData ) {
			const sw =
				colorSwatchData[ term.slug ] ||
				colorSwatchData[ term.name ] ||
				( term.id ? colorSwatchData[ String( term.id ) ] : null );
			if ( sw && sw.name ) candidates.push( sw.name.toLowerCase() );
		}
		return [ ...new Set( candidates ) ];
	};

	const attrSlugFor = ( attr: StoreApiAttribute ): string => {
		if ( attr.taxonomy ) return attr.taxonomy;
		// No taxonomy — resolve from variation data by trying every
		// candidate name for each term against the varKeyByValue map.
		for ( const term of attr.terms || [] ) {
			for ( const candidate of termCandidates( term ) ) {
				if ( varKeyByValue[ candidate ] )
					return varKeyByValue[ candidate ];
			}
		}
		return attr.name;
	};

	// Collect all variation values keyed by attribute slug so we can
	// resolve each term to its variation-compatible value.
	const varValuesByAttr: Record< string, Set< string > > = {};
	for ( const v of rawVariations ) {
		for ( const va of v.attributes || [] ) {
			const key = va.attribute || va.name || '';
			if ( key && va.value ) {
				if ( ! varValuesByAttr[ key ] )
					varValuesByAttr[ key ] = new Set();
				varValuesByAttr[ key ].add( va.value );
			}
		}
	}

	return product.attributes
		.filter( ( attr: StoreApiAttribute ) => attr.has_variations )
		.map( ( attr: StoreApiAttribute ) => {
			const slug = attrSlugFor( attr );
			const colorAttr = isColorSlug( slug );
			const varValues = varValuesByAttr[ slug ] || new Set< string >();

			const options: ResolvedOption[] = ( attr.terms || [] ).map(
				( term: StoreApiTerm ) => {
					const termSlug = term.slug || term.name;
					// For color attributes, prefer the display name from our
					// Color_Data_Manager swatch data.
					const swatch =
						colorAttr && colorSwatchData
							? colorSwatchData[ termSlug ] ||
								( term.id
									? colorSwatchData[ String( term.id ) ]
									: null )
							: null;

					// Resolve the variation-compatible value for this term.
					let varValue = termSlug;
					for ( const vv of varValues ) {
						const vvLower = vv.toLowerCase();
						for ( const candidate of termCandidates( term ) ) {
							if ( vvLower === candidate ) {
								varValue = vv;
								break;
							}
						}
						if ( varValue !== termSlug ) break;
					}

					return {
						name: swatch && swatch.name ? swatch.name : term.name,
						slug: termSlug,
						varValue,
						attrSlug: slug,
					};
				}
			);

			// Sort size options in logical apparel order (XS → S → M → … → 7XL).
			// Compare rather than subtract: unknown sizes rank Infinity, and
			// `Infinity - Infinity` is NaN, which makes the comparator incoherent and
			// the ordering of two unranked sizes implementation-defined.
			if ( isSizeAttr( slug, attr.name ) ) {
				options.sort( ( a: ResolvedOption, b: ResolvedOption ) => {
					const rankA = sizeRank( a.name );
					const rankB = sizeRank( b.name );
					if ( rankA === rankB ) return 0;
					return rankA < rankB ? -1 : 1;
				} );
			}

			return { name: attr.name, slug, options };
		} );
}

/**
 * Build simplified variation objects from a Store API product.
 *
 * The Store API returns variation attributes with only the display
 * name (e.g. "Size") but no taxonomy slug. The `nameToSlug` map
 * (built from resolved product attributes) lets us add the taxonomy
 * slug so matchVariation() can find the correct selectedAttributes key.
 *
 * The parent's `variations` list carries only id + attributes. Prices,
 * stock and image come from `details`: the same variations fetched from
 * the Store API itself (`?type=variation&parent=…`), so prices follow the
 * store's tax-display setting exactly as WooCommerce shows them elsewhere.
 * A variation missing from `details` (e.g. that request failed) falls back
 * to the parent's prices and stays selectable rather than falsely dimmed.
 */
export function buildVariations(
	product: StoreApiProduct,
	nameToSlug: Record< string, string > = {},
	details: StoreApiProduct[] = []
): ResolvedVariation[] {
	if ( ! product.variations || product.variations.length === 0 ) {
		return [];
	}

	const byId = new Map< number, StoreApiProduct >();
	for ( const detail of details ) {
		if ( detail && typeof detail.id === 'number' ) {
			byId.set( detail.id, detail );
		}
	}

	return product.variations.map( ( v: StoreApiVariation ) => {
		const detail = byId.get( v.id );
		const rawSrc = detail?.images?.[ 0 ]?.src || '';

		return {
			id: v.id,
			attributes: ( v.attributes || [] ).map(
				( attr: StoreApiVariationAttribute ) => ( {
					...attr,
					// Add the resolved taxonomy slug so matchVariation can use it.
					attribute:
						attr.attribute ||
						nameToSlug[ ( attr.name || '' ).toLowerCase() ] ||
						attr.name ||
						'',
				} )
			),
			// The variation's own image (WooCommerce falls back to the parent's),
			// applied to the gallery when this variation is matched.
			image: /^https?:\/\//i.test( rawSrc ) ? rawSrc : '',
			imageAlt:
				( detail?.images?.[ 0 ]?.alt as string ) || product.name || '',
			prices: detail?.prices || product.prices,
			inStock: detail ? detail.is_in_stock !== false : true,
			savings: detail ? productSavingsText( detail ) : '',
		};
	} );
}

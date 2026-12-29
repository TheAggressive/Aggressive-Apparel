/**
 * What a rendered page says about itself. Pure functions, shared by the live
 * site check and the Rank Math browser test so both judge a page the same way.
 */

/** JSON-LD types a page may describe only once. */
const SINGLE_TYPES = [ 'Organization', 'WebSite', 'BreadcrumbList', 'Product' ];

/**
 * A URL as written in markup, where WordPress spells `&` as `&#038;`.
 *
 * @param {string} text
 */
function decodeUrl( text ) {
	return text.replace( /&(?:amp|#0?38|#x26);/giu, '&' );
}

/** @param {string} html */
function withoutScripts( html ) {
	return html.replace( /<(script|style|template)\b[\s\S]*?<\/\1>/giu, '' );
}

/**
 * Problems with a public page's search metadata: a missing or repeated title,
 * canonical, description, robots directive or structured-data entity.
 *
 * @param {string} html
 * @returns {string[]}
 */
export function searchDataProblems( html ) {
	const head = withoutScripts( html.split( /<\/head>/iu )[ 0 ] );
	const count = ( pattern ) => [ ...head.matchAll( pattern ) ].length;
	const problems = [];

	for ( const [ label, pattern, minimum ] of [
		[ '<title>', /<title[\s>]/giu, 1 ],
		[ 'canonical link', /<link\b[^>]*\brel=["']canonical["']/giu, 1 ],
		[ 'meta description', /<meta\b[^>]*\bname=["']description["']/giu, 0 ],
		[ 'robots directive', /<meta\b[^>]*\bname=["']robots["']/giu, 0 ],
	] ) {
		const found = count( pattern );
		if ( found > 1 || found < minimum ) {
			problems.push( `${ found } × ${ label }` );
		}
	}

	const totals = new Map();
	const blocks = html.matchAll(
		/<script\b[^>]*\btype=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/giu
	);
	for ( const [ , json ] of blocks ) {
		let data;
		try {
			data = JSON.parse( json );
		} catch {
			problems.push( 'structured data that does not parse' );
			continue;
		}
		for ( const node of [ data ]
			.flat()
			.flatMap( ( item ) => item?.[ '@graph' ] ?? item ) ) {
			for ( const type of [ node?.[ '@type' ] ].flat() ) {
				totals.set( type, ( totals.get( type ) ?? 0 ) + 1 );
			}
		}
	}
	for ( const type of SINGLE_TYPES ) {
		if ( totals.get( type ) > 1 ) {
			problems.push(
				`${ totals.get( type ) } × ${ type } structured data`
			);
		}
	}

	return problems;
}

/**
 * Whether a page asks search engines to leave it out.
 *
 * @param {string} html
 */
export function isNoindex( html ) {
	return /<meta\b[^>]*name=["']robots["'][^>]*noindex/iu.test( html );
}

/**
 * Same-site pages linked from the given stretches of markup.
 *
 * @param {Iterable<string>} regions
 * @param {string} base
 * @returns {string[]} Absolute URLs without fragments.
 */
function linksIn( regions, base ) {
	const origin = new URL( base ).origin;
	const links = new Set();

	for ( const region of regions ) {
		for ( const [ , href ] of region.matchAll(
			/<a\b[^>]*?\shref="([^"]*)"/giu
		) ) {
			if ( href === '' || href.startsWith( '#' ) ) {
				continue;
			}
			const url = new URL( decodeUrl( href ), base );
			url.hash = '';
			// Signed-out visitors are meant to be redirected from these.
			if (
				url.origin !== origin ||
				/^\/(wp-admin|wp-login\.php|checkout|cdn-cgi)/u.test(
					url.pathname
				) ||
				/add-to-cart|customer-logout|_wpnonce/u.test( url.href )
			) {
				continue;
			}
			links.add( url.href );
		}
	}

	return [ ...links ];
}

/**
 * Same-site pages linked from the header, navigation and footer.
 *
 * @param {string} html
 * @param {string} base
 * @returns {string[]}
 */
export function menuLinks( html, base ) {
	const regions = withoutScripts( html ).matchAll(
		/<(header|nav|footer)\b[\s\S]*?<\/\1>/giu
	);
	return linksIn(
		[ ...regions ].map( ( [ region ] ) => region ),
		base
	);
}

/**
 * Every same-site page a page links to.
 *
 * @param {string} html
 * @param {string} base
 * @returns {string[]}
 */
export function pageLinks( html, base ) {
	return linksIn( [ withoutScripts( html ) ], base );
}

/**
 * A canonical that names a different address from the page's own.
 *
 * @param {string} html
 * @param {string} url
 * @returns {string | null}
 */
export function canonicalProblem( html, url ) {
	const [ tag ] =
		withoutScripts( html ).match(
			/<link\b[^>]*\brel=["']canonical["'][^>]*>/iu
		) ?? [];
	const href = tag?.match( /\bhref=["']([^"']*)["']/iu )?.[ 1 ];
	return href && new URL( decodeUrl( href ) ).href !== url
		? `canonical pointing to ${ href }`
		: null;
}

/**
 * Prices the server leaves empty for JavaScript to fill (WooPayments
 * Multi-currency in its cache-optimized mode).
 *
 * @param {string} html
 */
export function hasPlaceholderPrices( html ) {
	return /class="[^"]*\bwcpay-price-skeleton\b/u.test(
		withoutScripts( html )
	);
}

/**
 * Product gallery thumbnails that ask for a file far wider than they are
 * drawn (at most 100px).
 *
 * @param {string} html
 * @returns {number}
 */
export function oversizedThumbnails( html ) {
	const images = withoutScripts( html ).matchAll( /<img\b[^>]*>/giu );
	return [ ...images ].filter( ( [ image ] ) => {
		if (
			! image.includes(
				'wc-block-product-gallery-thumbnails__thumbnail__image'
			)
		) {
			return false;
		}
		const sizes = image.match( /\bsizes="([^"]*)"/u )?.[ 1 ] ?? '100vw';
		// `auto` uses the drawn width; only older browsers read the rest.
		if ( sizes.startsWith( 'auto,' ) ) {
			return false;
		}
		const last = sizes.split( ',' ).at( -1 ).trim();
		return ! /^\d+px$/u.test( last ) || Number.parseInt( last, 10 ) > 150;
	} ).length;
}

/**
 * The entries of a sitemap or sitemap index.
 *
 * @param {string} xml
 * @returns {{ url: string, hasImage: boolean }[]}
 */
export function sitemapEntries( xml ) {
	const entries = xml.matchAll( /<(url|sitemap)>([\s\S]*?)<\/\1>/gu );
	return [ ...entries ].map( ( [ , , entry ] ) => ( {
		url: decodeUrl(
			( entry.match( /<loc>([^<]*)<\/loc>/u )?.[ 1 ] ?? '' ).trim()
		),
		hasImage: entry.includes( '<image:image>' ),
	} ) );
}

/**
 * The WordPress version a page's own stylesheets name, or ''.
 *
 * @param {string} html
 */
export function wordpressVersion( html ) {
	return (
		html.match(
			/wp-includes\/(?:css|blocks)\/[^"']*[?&]ver=(\d+\.\d+(?:\.\d+)?)(?=["'&])/u
		)?.[ 1 ] ?? ''
	);
}

/**
 * The WooCommerce version a page's assets name, or ''.
 *
 * @param {string} html
 */
export function woocommerceVersion( html ) {
	return (
		html.match(
			/plugins\/woocommerce\/assets\/[^"']*[?&]ver=(?:wc-)?(\d+\.\d+\.\d+)(?=["'&])/u
		)?.[ 1 ] ?? ''
	);
}

/**
 * Whether a response came from a page cache (Cloudflare or the host's).
 *
 * @param {Headers} headers
 * @returns {{ cached: boolean, status: string }}
 */
export function cacheStatus( headers ) {
	const status =
		headers.get( 'cf-cache-status' ) ??
		headers.get( 'x-cache' ) ??
		'no header';
	return {
		cached: /HIT|STALE|UPDATING|REVALIDATED/iu.test( status ),
		status,
	};
}

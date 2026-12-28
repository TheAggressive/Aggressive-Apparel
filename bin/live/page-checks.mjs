/**
 * What a rendered page says about itself. Pure functions, shared by the live
 * site check and the Rank Math browser test so both judge a page the same way.
 */

/** JSON-LD types a page may describe only once. */
const SINGLE_TYPES = [ 'Organization', 'WebSite', 'BreadcrumbList', 'Product' ];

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
 * Same-site pages linked from the header, navigation and footer.
 *
 * @param {string} html
 * @param {string} base
 * @returns {string[]} Absolute URLs without fragments.
 */
export function menuLinks( html, base ) {
	const origin = new URL( base ).origin;
	const regions = withoutScripts( html ).matchAll(
		/<(header|nav|footer)\b[\s\S]*?<\/\1>/giu
	);
	const links = new Set();

	for ( const [ region ] of regions ) {
		for ( const [ , href ] of region.matchAll(
			/<a\b[^>]*?\shref="([^"]*)"/giu
		) ) {
			if ( href === '' || href.startsWith( '#' ) ) {
				continue;
			}
			const url = new URL( href.replaceAll( '&amp;', '&' ), base );
			url.hash = '';
			// Signed-out visitors are meant to be redirected from these.
			if (
				url.origin !== origin ||
				/^\/(wp-admin|wp-login\.php|checkout)/u.test( url.pathname ) ||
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

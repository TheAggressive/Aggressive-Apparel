#!/usr/bin/env node
/**
 * Read-only health check of a live store: menu links, page caching and
 * duplicate search data. It only sends GET requests.
 *
 *   pnpm check:live https://example.com
 */

import { pathToFileURL } from 'node:url';

import { cacheStatus, menuLinks, searchDataProblems } from './page-checks.mjs';

const USER_AGENT = 'aggressive-apparel-site-check';

/**
 * @param {string} siteUrl
 * @param {typeof fetch} [request]
 * @returns {Promise<{ failures: string[], warnings: string[] }>}
 */
export async function checkSite( siteUrl, request = fetch ) {
	const base = new URL( '/', siteUrl ).href;
	const failures = [];
	const warnings = [];
	const get = ( url ) =>
		request( url, {
			redirect: 'manual',
			headers: { 'user-agent': USER_AGENT },
			signal: AbortSignal.timeout( 30_000 ),
		} );
	const path = ( url ) => new URL( url ).pathname + new URL( url ).search;

	const home = await get( base );
	if ( home.status !== 200 ) {
		return { failures: [ `Home returned ${ home.status }` ], warnings };
	}
	const homeHtml = await home.text();

	// Menu links: each must load directly, with no redirect on the way.
	const links = menuLinks( homeHtml, base );
	if ( links.length === 0 ) {
		failures.push( 'No menu links found on the home page' );
	}
	for ( const link of links ) {
		const response = await get( link );
		if ( response.status >= 300 && response.status < 400 ) {
			failures.push(
				`Menu link ${ path( link ) } redirects to ${ response.headers.get( 'location' ) }`
			);
		} else if ( response.status !== 200 ) {
			failures.push(
				`Menu link ${ path( link ) } returned ${ response.status }`
			);
		}
	}

	// Page caching: the second request for a page must come from the cache.
	for ( const url of [ base, new URL( '/shop/', base ).href ] ) {
		await ( await get( url ) ).arrayBuffer();
		const { cached, status } = cacheStatus( ( await get( url ) ).headers );
		if ( ! cached ) {
			failures.push(
				`${ path( url ) } is not served from the page cache (${ status })`
			);
		}
	}
	// Ad and shopping clicks add their own parameters. A value nobody has
	// requested before is only a cache hit when the cache ignores it.
	for ( const parameter of [ 'srsltid', 'ttclid' ] ) {
		const url = `${ base }?${ parameter }=check${ Date.now() }`;
		const { cached, status } = cacheStatus( ( await get( url ) ).headers );
		if ( ! cached ) {
			warnings.push(
				`Visits with ?${ parameter }= skip the page cache (${ status }); set the cache to ignore it`
			);
		}
	}

	// Search data on the home page, the shop, a product and its category.
	const pages = new Set( [ base, new URL( '/shop/', base ).href ] );
	const store = await get(
		new URL( '/wp-json/wc/store/v1/products?per_page=1', base ).href
	);
	const [ product ] = store.status === 200 ? await store.json() : [];
	if ( product ) {
		pages.add( product.permalink );
		if ( product.categories?.[ 0 ]?.link ) {
			pages.add( product.categories[ 0 ].link );
		}
	} else {
		failures.push( 'The Store API returned no product to check' );
	}
	for ( const url of pages ) {
		const response = await get( url );
		if ( response.status !== 200 ) {
			failures.push( `${ path( url ) } returned ${ response.status }` );
			continue;
		}
		for ( const problem of searchDataProblems( await response.text() ) ) {
			failures.push( `${ path( url ) } has ${ problem }` );
		}
	}

	return { failures, warnings };
}

async function main() {
	const siteUrl = process.argv[ 2 ] ?? process.env.SITE_URL;
	if ( ! siteUrl ) {
		console.error( 'Usage: pnpm check:live <site URL>' );
		process.exit( 2 );
	}

	const { failures, warnings } = await checkSite( siteUrl );
	const annotate = process.env.GITHUB_ACTIONS === 'true';
	for ( const warning of warnings ) {
		console.log(
			`${ annotate ? '::warning::' : 'warning: ' }${ warning }`
		);
	}
	for ( const failure of failures ) {
		console.log( `${ annotate ? '::error::' : 'FAIL: ' }${ failure }` );
	}
	console.log(
		`${ siteUrl }: ${ failures.length } failure(s), ${ warnings.length } warning(s).`
	);
	process.exitCode = failures.length > 0 ? 1 : 0;
}

if (
	process.argv[ 1 ] &&
	import.meta.url === pathToFileURL( process.argv[ 1 ] ).href
) {
	await main();
}

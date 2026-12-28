#!/usr/bin/env node
/**
 * Read-only health check of a live store: links, page caching, search data,
 * prices, images and the sitemap. It only sends GET requests.
 *
 *   pnpm check:live https://example.com
 */

import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

import {
	cacheStatus,
	canonicalProblem,
	hasPlaceholderPrices,
	isNoindex,
	menuLinks,
	oversizedThumbnails,
	pageLinks,
	searchDataProblems,
	sitemapEntries,
	woocommerceVersion,
	wordpressVersion,
} from './page-checks.mjs';

/* global Headers */
const USER_AGENT = 'aggressive-apparel-site-check';

/** How many products' own pages are read. */
const SAMPLE_PRODUCTS = 3;

/** The most products the Store API returns at once. */
const PRODUCTS_PER_PAGE = 100;

/** How many products absent from the sitemap are opened to see why. */
const ABSENT_PRODUCTS_READ = 20;

/** The versions the browser tests run, which should be the store's. */
function testedVersions() {
	return JSON.parse(
		readFileSync( new URL( '../ci/production.json', import.meta.url ) )
	);
}

/**
 * GET without following redirects. A dropped connection, a rate limit or a
 * server error is asked again once, so a passing fault does not raise an alarm;
 * a lasting one is reported like any other status (0: no answer at all).
 *
 * @param {typeof fetch} request
 * @returns {( url: string ) => Promise<Response>}
 */
function retrying( request ) {
	const once = ( url ) =>
		request( url, {
			redirect: 'manual',
			headers: { 'user-agent': USER_AGENT },
			signal: AbortSignal.timeout( 30_000 ),
		} ).catch( () => null );

	return async ( url ) => {
		let response = await once( url );
		if ( ! response || response.status === 429 || response.status >= 500 ) {
			await response?.body?.cancel();
			response = await once( url );
		}
		return (
			response ?? {
				status: 0,
				headers: new Headers(),
				body: null,
				text: async () => '',
				json: async () => null,
				arrayBuffer: async () => new ArrayBuffer( 0 ),
			}
		);
	};
}

/**
 * Every product the store lists, a page of the Store API at a time.
 *
 * @param {object} site
 * @param {string} site.base
 * @param {( url: string ) => Promise<Response>} site.get
 * @param {string[]} site.failures
 * @returns {Promise<{ permalink: string, categories?: { link: string }[] }[]>}
 */
async function catalog( { base, get, failures } ) {
	const products = [];
	// Capped, so an API that ignores `page` cannot loop for ever.
	for ( let page = 1; page <= 100; page++ ) {
		const response = await get(
			new URL(
				`/wp-json/wc/store/v1/products?per_page=${ PRODUCTS_PER_PAGE }&page=${ page }`,
				base
			).href
		);
		const batch = response.status === 200 ? await response.json() : null;
		if ( ! Array.isArray( batch ) ) {
			failures.push(
				`Page ${ page } of the Store API products returned ${ response.status }`
			);
			break;
		}
		products.push( ...batch );
		if ( batch.length < PRODUCTS_PER_PAGE ) {
			break;
		}
	}
	return products;
}

/**
 * Every product is in the sitemap with an image, and the other entries are
 * pages search engines may index. A product set to noindex belongs outside it.
 *
 * @param {object} site
 * @param {string} site.base
 * @param {( url: string ) => Promise<Response>} site.get
 * @param {( url: string ) => string} site.path
 * @param {{ permalink: string }[]} site.products
 * @param {string[]} site.failures
 * @param {string[]} site.warnings
 */
async function checkSitemap( {
	base,
	get,
	path,
	products,
	failures,
	warnings,
} ) {
	const index = await get( new URL( '/sitemap_index.xml', base ).href );
	if ( index.status !== 200 ) {
		failures.push( `The sitemap returned ${ index.status }` );
		return;
	}
	const productPages = new Set( products.map( ( item ) => item.permalink ) );
	const listed = new Set();
	let withoutImage = 0;

	for ( const { url: sitemap } of sitemapEntries( await index.text() ) ) {
		const response = await get( sitemap );
		if ( response.status !== 200 ) {
			failures.push(
				`${ path( sitemap ) } returned ${ response.status }`
			);
			continue;
		}
		for ( const entry of sitemapEntries( await response.text() ) ) {
			if ( productPages.has( entry.url ) ) {
				listed.add( entry.url );
				withoutImage += entry.hasImage ? 0 : 1;
				continue;
			}
			const page = await get( entry.url );
			const html = page.status === 200 ? await page.text() : '';
			const noindex = isNoindex( html );
			if ( page.status !== 200 || noindex ) {
				warnings.push(
					`The sitemap lists ${ path( entry.url ) }, which ${ noindex ? 'is noindex' : `returned ${ page.status }` }`
				);
			}
		}
	}
	const absent = [ ...productPages ].filter( ( url ) => ! listed.has( url ) );
	let missing = absent.length;
	for ( const url of absent.slice( 0, ABSENT_PRODUCTS_READ ) ) {
		const page = await get( url );
		if ( page.status === 200 && isNoindex( await page.text() ) ) {
			missing -= 1;
		}
	}
	if ( missing > 0 ) {
		failures.push(
			`${ missing } of ${ productPages.size } products are not in the sitemap`
		);
	}
	if ( withoutImage > 0 ) {
		failures.push(
			`${ withoutImage } of ${ listed.size } products have no image in the sitemap`
		);
	}
}

/**
 * @param {string} siteUrl
 * @param {typeof fetch} [request]
 * @param {{ wordpress: string, woocommerce: string }} [tested]
 * @returns {Promise<{ failures: string[], warnings: string[] }>}
 */
export async function checkSite(
	siteUrl,
	request = fetch,
	tested = testedVersions()
) {
	const base = new URL( '/', siteUrl ).href;
	const failures = [];
	const warnings = [];
	const get = retrying( request );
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
		let { cached, status } = cacheStatus( ( await get( url ) ).headers );
		if ( ! cached ) {
			// One miss can be a purge or a cold edge; two in a row is not.
			( { cached, status } = cacheStatus(
				( await get( url ) ).headers
			) );
		}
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

	for ( const [ name, running, expected ] of [
		[ 'WordPress', wordpressVersion( homeHtml ), tested.wordpress ],
		[ 'WooCommerce', woocommerceVersion( homeHtml ), tested.woocommerce ],
	] ) {
		if ( running && running !== expected ) {
			warnings.push(
				`The store runs ${ name } ${ running }; the tests run ${ expected }`
			);
		}
	}

	// The home page, the shop, a few products and their categories.
	const products = await catalog( { base, get, failures } );
	if ( products.length === 0 ) {
		failures.push( 'The Store API returned no product to check' );
	}
	const pages = new Set( [ base, new URL( '/shop/', base ).href ] );
	const sample = products.slice( 0, SAMPLE_PRODUCTS );
	for ( const product of sample ) {
		pages.add( product.permalink );
		if ( product.categories?.[ 0 ]?.link ) {
			pages.add( product.categories[ 0 ].link );
		}
	}

	// Each linked page, and the first page that links to it.
	const linked = new Map();
	for ( const url of pages ) {
		const response = await get( url );
		if ( response.status !== 200 ) {
			failures.push( `${ path( url ) } returned ${ response.status }` );
			continue;
		}
		const html = await response.text();
		const problems = searchDataProblems( html );
		const canonical = canonicalProblem( html, url );
		if ( canonical ) {
			problems.push( canonical );
		}
		if ( hasPlaceholderPrices( html ) ) {
			problems.push( 'prices that only JavaScript fills in' );
		}
		const thumbnails = oversizedThumbnails( html );
		if ( thumbnails > 0 ) {
			problems.push(
				`${ thumbnails } × oversized gallery thumbnail files`
			);
		}
		for ( const problem of problems ) {
			failures.push( `${ path( url ) } has ${ problem }` );
		}
		for ( const link of pageLinks( html, base ) ) {
			if ( ! linked.has( link ) ) {
				linked.set( link, url );
			}
		}
	}

	// Links within those pages must lead somewhere.
	for ( const [ link, from ] of linked ) {
		if ( links.includes( link ) || pages.has( link ) ) {
			continue;
		}
		const response = await get( link );
		await response.body?.cancel();
		if ( response.status >= 400 ) {
			failures.push(
				`${ path( from ) } links to ${ path( link ) }, which returned ${ response.status }`
			);
		}
	}

	await checkSitemap( { base, get, path, products, failures, warnings } );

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

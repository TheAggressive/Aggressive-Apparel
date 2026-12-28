import assert from 'node:assert/strict';
import test from 'node:test';

/* global Response */
import { checkSite } from './check-site.mjs';
import { searchDataProblems } from './page-checks.mjs';

const BASE = 'https://store.example/';

const page = ( { head = '', ld = [], menu = '' } = {} ) =>
	`<html><head><title>Store</title><link rel="canonical" href="${ BASE }">${ head }` +
	ld
		.map(
			( data ) =>
				`<script type="application/ld+json">${ JSON.stringify( data ) }</script>`
		)
		.join( '' ) +
	`</head><body><header><nav>${ menu }</nav></header>` +
	'<svg><title>icon</title></svg></body></html>';

/**
 * A store that answers from a table of path → response parts.
 *
 * @param {Record<string, { status?: number, body?: string, headers?: Record<string, string> }>} routes
 */
function store( routes ) {
	return async ( url ) => {
		const { pathname, search } = new URL( url );
		const route = routes[ pathname + search ] ??
			routes[ pathname ] ?? {
				status: 404,
			};
		return new Response( route.body ?? '', {
			status: route.status ?? 200,
			headers: { 'cf-cache-status': 'HIT', ...route.headers },
		} );
	};
}

const products = JSON.stringify( [
	{
		permalink: `${ BASE }product/tee/`,
		categories: [ { link: `${ BASE }shop/tees/` } ],
	},
] );

const healthy = {
	'/': {
		body: page( {
			menu:
				'<a href="/shop/">Shop</a><a href="#top">Top</a>' +
				'<a href="https://elsewhere.example/">Away</a>',
		} ),
	},
	'/shop/': { body: page() },
	'/product/tee/': { body: page() },
	'/shop/tees/': { body: page() },
	'/wp-json/wc/store/v1/products?per_page=1': { body: products },
};

test( 'a healthy store has nothing to report', async () => {
	assert.deepEqual( await checkSite( BASE, store( healthy ) ), {
		failures: [],
		warnings: [],
	} );
} );

test( 'broken and redirecting menu links are failures', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/': {
				body: page( {
					menu: '<a href="/gone/">G</a><a href="/old">O</a>',
				} ),
			},
			'/old': { status: 301, headers: { location: '/old/' } },
		} )
	);
	assert.deepEqual( result.failures, [
		'Menu link /gone/ returned 404',
		'Menu link /old redirects to /old/',
	] );
} );

test( 'an uncached page fails, an uncached tracking parameter warns', async () => {
	const bypass = { 'cf-cache-status': 'BYPASS' };
	const tracked = await checkSite( BASE, async ( url ) =>
		store(
			new URL( url ).search.startsWith( '?srsltid' )
				? { '/': { headers: bypass } }
				: healthy
		)( url )
	);
	assert.deepEqual( tracked.failures, [] );
	assert.equal( tracked.warnings.length, 1 );
	assert.match( tracked.warnings[ 0 ], /\?srsltid= skip the page cache/u );

	const uncached = await checkSite(
		BASE,
		store( {
			...healthy,
			'/shop/': { body: page(), headers: bypass },
		} )
	);
	assert.deepEqual( uncached.failures, [
		'/shop/ is not served from the page cache (BYPASS)',
	] );
} );

test( 'repeated search data is named', () => {
	const organization = { '@type': 'Organization' };
	assert.deepEqual(
		searchDataProblems(
			page( {
				head: `<link rel="canonical" href="${ BASE }x">`,
				ld: [ { '@graph': [ organization ] }, organization ],
			} )
		),
		[ '2 × canonical link', '2 × Organization structured data' ]
	);
	// A publisher reference inside another entity is not a second entity.
	assert.deepEqual(
		searchDataProblems(
			page( {
				ld: [
					{ '@graph': [ organization, { publisher: organization } ] },
				],
			} )
		),
		[]
	);
} );

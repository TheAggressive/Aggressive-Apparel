import assert from 'node:assert/strict';
import test from 'node:test';

/* global Response */
import { checkSite } from './check-site.mjs';
import { searchDataProblems } from './page-checks.mjs';

const BASE = 'https://store.example/';

const page = ( {
	head = '',
	ld = [],
	menu = '',
	main = '',
	canonical = '',
} = {} ) =>
	`<html><head><title>Store</title><link rel="canonical" href="${ BASE }${ canonical }">${ head }` +
	ld
		.map(
			( data ) =>
				`<script type="application/ld+json">${ JSON.stringify( data ) }</script>`
		)
		.join( '' ) +
	`</head><body><header><nav>${ menu }</nav></header><div>${ main }</div>` +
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

const SITEMAPS = `<sitemapindex><sitemap><loc>${ BASE }s.xml</loc></sitemap></sitemapindex>`;
const entry = ( path, extra = '' ) =>
	`<url><loc>${ BASE }${ path }</loc>${ extra }</url>`;
const image = '<image:image></image:image>';

const healthy = {
	'/': {
		body: page( {
			menu:
				'<a href="/shop/">Shop</a><a href="#top">Top</a>' +
				'<a href="https://elsewhere.example/">Away</a>',
		} ),
	},
	'/shop/': { body: page( { canonical: 'shop/' } ) },
	'/product/tee/': { body: page( { canonical: 'product/tee/' } ) },
	'/shop/tees/': { body: page( { canonical: 'shop/tees/' } ) },
	'/wp-json/wc/store/v1/products?per_page=100&page=1': { body: products },
	'/sitemap_index.xml': { body: SITEMAPS },
	'/s.xml': {
		body: `<urlset>${ entry( 'shop/' ) }${ entry( 'product/tee/', image ) }</urlset>`,
	},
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
			'/shop/': {
				body: page( { canonical: 'shop/' } ),
				headers: bypass,
			},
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

test( 'a wrong canonical, a dead link and empty prices are failures', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/product/tee/': {
				body: page( {
					main:
						'<a href="/collection/mens/">Mens</a>' +
						'<bdi class="wcpay-price-skeleton"></bdi>' +
						'<img class="wc-block-product-gallery-thumbnails__thumbnail__image" sizes="(max-width: 300px) 100vw, 300px">',
				} ),
			},
		} )
	);
	assert.deepEqual( result.failures, [
		`/product/tee/ has canonical pointing to ${ BASE }`,
		'/product/tee/ has prices that only JavaScript fills in',
		'/product/tee/ has 1 × oversized gallery thumbnail files',
		'/product/tee/ links to /collection/mens/, which returned 404',
	] );
} );

test( 'a product without a sitemap image fails, a stray entry warns', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/s.xml': {
				body: `<urlset>${ entry( 'product/tee/' ) }${ entry( 'cart/' ) }</urlset>`,
			},
			'/cart/': {
				body: page( {
					head: '<meta name="robots" content="noindex, follow">',
				} ),
			},
		} )
	);
	assert.deepEqual( result.failures, [
		'1 of 1 products have no image in the sitemap',
	] );
	assert.deepEqual( result.warnings, [
		'The sitemap lists /cart/, which is noindex',
	] );
} );

test( 'a product missing from the sitemap fails', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/s.xml': { body: `<urlset>${ entry( 'shop/' ) }</urlset>` },
		} )
	);
	assert.deepEqual( result.failures, [
		'1 of 1 products are not in the sitemap',
	] );
} );

test( 'a noindex product belongs outside the sitemap', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/product/tee/': {
				body: page( {
					canonical: 'product/tee/',
					head: '<meta name="robots" content="noindex, follow">',
				} ),
			},
			'/s.xml': { body: `<urlset>${ entry( 'shop/' ) }</urlset>` },
		} )
	);
	assert.deepEqual( result.failures, [] );
} );

test( 'every page of the catalog is read', async () => {
	const many = Array.from( { length: 101 }, ( _, i ) => ( {
		permalink: `${ BASE }product/p${ i }/`,
	} ) );
	const routes = {
		...healthy,
		'/wp-json/wc/store/v1/products?per_page=100&page=1': {
			body: JSON.stringify( many.slice( 0, 100 ) ),
		},
		'/wp-json/wc/store/v1/products?per_page=100&page=2': {
			body: JSON.stringify( many.slice( 100 ) ),
		},
		'/s.xml': {
			body: `<urlset>${ many
				.map( ( _, i ) => entry( `product/p${ i }/`, image ) )
				.join( '' ) }</urlset>`,
		},
	};
	for ( const i of [ 0, 1, 2 ] ) {
		routes[ `/product/p${ i }/` ] = {
			body: page( { canonical: `product/p${ i }/` } ),
		};
	}
	assert.deepEqual( await checkSite( BASE, store( routes ) ), {
		failures: [],
		warnings: [],
	} );

	const short = await checkSite(
		BASE,
		store( {
			...routes,
			'/wp-json/wc/store/v1/products?per_page=100&page=2': {
				status: 404,
			},
		} )
	);
	assert.equal(
		short.failures[ 0 ],
		'Page 2 of the Store API products returned 404'
	);
} );

test( 'an address WordPress escaped is followed whole', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/product/tee/': {
				body: page( {
					canonical: 'product/tee/',
					main: '<a href="/shop/?a=1&#038;b=2">Filtered</a>',
				} ),
			},
			'/shop/?a=1&b=2': { status: 404 },
		} )
	);
	assert.deepEqual( result.failures, [
		'/product/tee/ links to /shop/?a=1&b=2, which returned 404',
	] );
} );

test( 'versions the tests do not run are warnings', async () => {
	const result = await checkSite(
		BASE,
		store( {
			...healthy,
			'/': {
				body: page( {
					menu: '<a href="/shop/">Shop</a>',
					main:
						'<link href="/wp-includes/css/a.css?ver=7.2">' +
						'<script src="/wp-content/plugins/woocommerce/assets/a.js?ver=11.4.1"></script>',
				} ),
			},
		} ),
		{ wordpress: '7.1', woocommerce: '11.3.0' }
	);
	assert.deepEqual( result.warnings, [
		'The store runs WordPress 7.2; the tests run 7.1',
		'The store runs WooCommerce 11.4.1; the tests run 11.3.0',
	] );
} );

test( 'a passing fault is retried, a lasting one is reported', async () => {
	const seen = new Map();
	const flaky = async ( url ) => {
		const { pathname } = new URL( url );
		const calls = ( seen.get( pathname ) ?? 0 ) + 1;
		seen.set( pathname, calls );
		if ( pathname === '/shop/tees/' && calls === 1 ) {
			throw new TypeError( 'connection reset' );
		}
		if ( pathname === '/product/tee/' ) {
			throw new TypeError( 'connection reset' );
		}
		return store( healthy )( url );
	};
	const result = await checkSite( BASE, flaky );
	assert.deepEqual( result.failures, [ '/product/tee/ returned 0' ] );
} );

test( 'one cache miss is not a failure', async () => {
	let shop = 0;
	const result = await checkSite( BASE, async ( url ) => {
		const response = await store( healthy )( url );
		if ( new URL( url ).pathname === '/shop/' && ++shop === 2 ) {
			response.headers.set( 'cf-cache-status', 'MISS' );
		}
		return response;
	} );
	assert.deepEqual( result.failures, [] );
} );

import { test, expect } from '@playwright/test';
import { searchDataProblems } from '../../bin/live/page-checks.mjs';
import { ownAttributePhp, ownPostPhp, ownTermPhp } from './fixture-cleanup';
import { wpCli } from './wp-cli';

/**
 * The theme beside Rank Math, which owns the store's search metadata: one of
 * each tag and entity per page, and the theme's audience landing pages
 * described through Rank Math rather than next to it.
 */

const OWNER = 'rank-math-seo';

interface Pages {
	category: string;
	product: string;
	landing: string;
}

const FIXTURE_PHP = `
if (!defined('RANK_MATH_VERSION')) {
  throw new RuntimeException('Rank Math must be active for this suite.');
}
if (!wc_attribute_taxonomy_id_by_name('collection')) {
  $attribute_id = wc_create_attribute(array('name' => 'Collection', 'slug' => 'collection'));
  if (is_wp_error($attribute_id)) {
    throw new RuntimeException($attribute_id->get_error_message());
  }
  ${ ownAttributePhp( '$attribute_id' ) }
}
if (!taxonomy_exists('pa_collection')) {
  register_taxonomy('pa_collection', array('product'), array('hierarchical' => false));
}
$mens = get_term_by('slug', 'mens', 'pa_collection');
if (!$mens) {
  $created = wp_insert_term('Mens', 'pa_collection', array('slug' => 'mens'));
  $mens = get_term($created['term_id'], 'pa_collection');
  ${ ownTermPhp( '$mens->term_id', OWNER ) }
}
$category = get_term_by('slug', 'e2e-seo', 'product_cat');
if (!$category) {
  $created = wp_insert_term('E2E SEO', 'product_cat', array('slug' => 'e2e-seo'));
  $category = get_term($created['term_id'], 'product_cat');
  ${ ownTermPhp( '$category->term_id', OWNER ) }
}
$attribute = new WC_Product_Attribute();
$attribute->set_id(wc_attribute_taxonomy_id_by_name('collection'));
$attribute->set_name('pa_collection');
$attribute->set_options(array((int) $mens->term_id));
$attribute->set_visible(true);
$product = new WC_Product_Simple();
$product->set_name('E2E SEO Tee');
$product->set_regular_price('20');
$product->set_date_created('2000-01-01T00:00:00+00:00');
$product->set_category_ids(array($category->term_id));
$product->set_attributes(array($attribute));
$product_id = $product->save();
wp_set_object_terms($product_id, array((int) $mens->term_id), 'pa_collection');
${ ownPostPhp( '$product_id', OWNER ) }
echo wp_json_encode(array(
  'id' => $product_id,
  'category' => get_term_link($category),
  'product' => get_permalink($product_id),
));
`;

let pages: Pages;
let productId = 0;

test.use( { storageState: { cookies: [], origins: [] } } );

test.beforeAll( () => {
	const data = JSON.parse( wpCli( [ 'eval', FIXTURE_PHP ] ) );
	productId = Number( data.id );
	// A second request, so the taxonomy and its landing page are registered.
	const landing = wpCli( [
		'eval',
		`echo Aggressive_Apparel\\WooCommerce\\Audience_Landing_Pages::url('mens');`,
	] );
	pages = { category: data.category, product: data.product, landing };
} );

test.afterAll( () => {
	if ( productId ) {
		wpCli( [ 'post', 'delete', String( productId ), '--force' ] );
	}
} );

for ( const name of [
	'home',
	'shop',
	'category',
	'product',
	'landing',
] as const ) {
	test( `the ${ name } page describes itself once`, async ( { page } ) => {
		const url =
			{ home: '/', shop: '/shop/' }[ name as 'home' | 'shop' ] ??
			pages[ name as keyof Pages ];
		const response = await page.goto( url );
		expect( response?.status() ).toBe( 200 );

		const html = ( await response!.text() ) as string;
		// Proves the metadata under test is Rank Math's.
		expect( html ).toContain( 'class="rank-math-schema' );
		expect( searchDataProblems( html ) ).toEqual( [] );
	} );
}

test( 'an audience landing page is canonical and titled for its audience', async ( {
	page,
} ) => {
	await page.goto( pages.landing );

	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute(
		'href',
		pages.landing
	);
	await expect( page ).toHaveTitle( /Mens/i );
} );

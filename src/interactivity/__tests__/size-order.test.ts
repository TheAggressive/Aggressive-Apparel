/**
 * The size order shared with the server (Test_Size_Order).
 */
jest.mock(
	'@aggressive-apparel/helpers',
	() => ( { stripTags: ( value: string ) => value } ),
	{ virtual: true }
);
import contract from '../quick-view/size-order.json';
import { sizeRank } from '../quick-view/product-data';

describe( 'sizeRank', () => {
	it( 'lists sizes smallest first', () => {
		const shuffled = [ ...contract.smallestFirst ].sort();

		expect(
			shuffled.sort( ( a, b ) => sizeRank( a ) - sizeRank( b ) )
		).toEqual( contract.smallestFirst );
	} );

	it.each( contract.sameSize )( 'treats %s as %s', ( letters, numbered ) => {
		expect( sizeRank( letters ) ).toBe( sizeRank( numbered ) );
	} );
} );

/**
 * Reviewer flow 4 (SPEC 10): a blind count. The count is created with "Blind
 * count" ticked; a Stock Counter counts it on the count screen and no expected
 * or current stock reaches their browser (SPEC 7.3: not in HTML, JSON or JS).
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, unique } = require( '../utils/store' );
const { openAdmin, logIn, countQuantity } = require( '../utils/ui' );

test( '4. blind count', async ( { page, api, counter, browser, baseURL } ) => {
	// An unusual stock figure, so it can be searched for in everything sent.
	const product = await createProduct( api, { stock: 7319 } );
	const title = `E2E blind ${ unique() }`;

	await openAdmin( page, 'counts', { tab: 'new' } );
	await page.getByLabel( 'Title' ).fill( title );
	await page.getByLabel( 'Full: every product that tracks stock' ).check();
	await page.getByLabel( 'Blind count' ).check();
	await page.getByRole( 'button', { name: 'Create and open' } ).click();
	await expect(
		page.getByRole( 'link', { name: 'Open the count screen' } )
	).toBeVisible();
	const count = (
		await api.get( '/ext-sia/v1/counts', { per_page: 50 } )
	).find( ( c ) => c.title === title );
	expect( count.blind ).toBe( true );

	const context = await browser.newContext( {
		baseURL,
		storageState: { cookies: [], origins: [] },
	} );
	const screen = await context.newPage();
	const seen = [];
	screen.on( 'response', async ( response ) => {
		if (
			[ 'document', 'xhr', 'fetch', 'script' ].includes(
				response.request().resourceType()
			)
		) {
			seen.push( {
				url: response.url(),
				body: await response.text().catch( () => '' ),
			} );
		}
	} );
	try {
		await logIn( screen, counter.login, counter.password );
		// Count-only users land on the count screen.
		await expect( screen ).toHaveURL( /page=ext-sia-count/ );
		await screen.goto( count.screen_url );
		await countQuantity( screen, product.sku, 7300 );

		await expect(
			screen.locator( '#ext-sia-count-root' )
		).not.toContainText( 'In stock' );
		await expect(
			screen.locator( '#ext-sia-count-root' )
		).not.toContainText( '7319' );
		for ( const { url, body } of seen ) {
			expect( body, url ).not.toMatch(
				/"(stock_quantity|expected_at_count|recount_expected)"/
			);
			// The figure as a JSON value (ids and nonces may contain the digits).
			expect( body, url ).not.toMatch(
				/[:[,]\s*"?7319(\.0+)?"?\s*[,}\]]/
			);
		}
	} finally {
		await context.close();
		await api.post( `/ext-sia/v1/counts/${ count.id }/cancel` );
	}
} );

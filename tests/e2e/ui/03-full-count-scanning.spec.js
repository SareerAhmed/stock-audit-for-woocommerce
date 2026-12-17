/**
 * Reviewer flow 3 (SPEC 10): a full count, counted on the count screen by
 * scanning (tally mode) and by typing a quantity.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, unique } = require( '../utils/store' );
const { openAdmin, scanOnScreen, countQuantity } = require( '../utils/ui' );

test( '3. full count with scanning', async ( { page, api } ) => {
	const tallied = await createProduct( api, { stock: 5 } );
	const typed = await createProduct( api, { stock: 9 } );
	const title = `E2E full ${ unique() }`;

	await openAdmin( page, 'counts', { tab: 'new' } );
	await page.getByLabel( 'Title' ).fill( title );
	await page.getByLabel( 'Full: every product that tracks stock' ).check();
	await page.getByRole( 'button', { name: 'Create and open' } ).click();

	const link = page.getByRole( 'link', { name: 'Open the count screen' } );
	await expect( link ).toBeVisible();
	const count = (
		await api.get( '/ext-sia/v1/counts', { per_page: 50 } )
	).find( ( c ) => c.title === title );
	expect( count.kind ).toBe( 'full' );
	expect( count.status ).toBe( 'open' );

	try {
		// The link opens a new tab; open the same address here.
		await page.goto( await link.getAttribute( 'href' ) );
		await page.getByRole( 'radio', { name: 'Tally: +1 per scan' } ).click();
		for ( let i = 0; i < 3; i++ ) {
			await scanOnScreen( page, tallied.sku );
		}
		await countQuantity( page, typed.sku, 4 );

		const lines = await api.get( `/ext-sia/v1/counts/${ count.id }/lines`, {
			per_page: 500,
		} );
		expect(
			lines.find( ( l ) => l.product_id === tallied.id ).counted_qty
		).toBe( 3 );
		expect(
			lines.find( ( l ) => l.product_id === typed.id ).counted_qty
		).toBe( 4 );

		// Progress is shown on the count page.
		await openAdmin( page, 'counts', { count: count.id } );
		await expect( page.getByText( title ) ).toBeVisible();
		await expect( page.locator( '.ext-sia-page' ) ).toContainText(
			/\d+\s*\/\s*\d+|%/
		);
	} finally {
		await api.post( `/ext-sia/v1/counts/${ count.id }/cancel` );
	}
} );

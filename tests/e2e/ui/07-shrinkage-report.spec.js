/**
 * Reviewer flow 7 (SPEC 10): the shrinkage report for this month, and its
 * click-through to the Stock Ledger with the same total.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct } = require( '../utils/store' );
const { openAdmin } = require( '../utils/ui' );

test( '7. shrinkage report', async ( { page, api } ) => {
	const product = await createProduct( api, { stock: 10, price: '15.00' } );
	await api.post(
		'/ext-sia/v1/adjustments',
		{
			mode: 'remove',
			reason: 'damaged',
			lines: [ { product_id: product.id, qty: 2 } ],
		},
		201
	);

	await openAdmin( page, 'reports', { tab: 'shrinkage' } );
	const tiles = page.locator( '.ext-sia-tiles' );
	await expect( tiles ).toContainText( 'Loss at cost' );
	await expect( tiles ).toContainText( 'Loss at retail' );
	await expect( tiles ).toHaveAttribute( 'aria-busy', 'false' );
	await expect( page.getByText( 'Damaged' ).first() ).toBeVisible();

	const report = await api.get( '/ext-sia/v1/reports/shrinkage', {} );
	await tiles.locator( 'a.ext-sia-drill' ).first().click();
	await expect( page ).toHaveURL( /page=ext-sia-ledger/ );
	await expect( page ).toHaveURL( /shrinkage=1/ );
	await expect(
		page.locator( 'tr', { hasText: product.name } ).first()
	).toContainText( 'Damaged' );

	// The ledger behind the figure has the same number of lines and units.
	const filters = Object.fromEntries( new URL( page.url() ).searchParams );
	delete filters.page;
	const totals = await api.get( '/ext-sia/v1/ledger/totals', filters );
	expect( totals.count ).toBe( report.totals.lines );
	expect( Math.abs( totals.qty_change ) ).toBe( report.totals.units );
} );

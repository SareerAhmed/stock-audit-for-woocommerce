/**
 * Reviewer flow 2 (SPEC 10): a bulk adjustment with preview, then its undo.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, stockOf, ledger } = require( '../utils/store' );
const { openAdmin, acceptNextDialog } = require( '../utils/ui' );

test( '2. bulk adjustment and undo', async ( { page, api } ) => {
	const a = await createProduct( api, { stock: 10 } );
	const b = await createProduct( api, { stock: 20 } );

	await openAdmin( page, 'adjustments', { tab: 'adjust' } );
	await page.getByLabel( 'Change', { exact: true } ).selectOption( 'remove' );
	await page
		.getByLabel( 'Reason', { exact: true } )
		.selectOption( { label: 'Damaged' } );
	await page.getByRole( 'button', { name: 'Paste a list' } ).click();
	await page
		.getByLabel( 'One product per line: SKU or barcode, then the quantity' )
		.fill( `${ a.sku }, 2\n${ b.sku }, 3` );
	await page.getByRole( 'button', { name: 'Add lines' } ).click();
	await expect( page.getByText( a.name ) ).toBeVisible();
	await expect( page.getByText( b.name ) ).toBeVisible();

	await page.getByRole( 'button', { name: 'Preview changes' } ).click();
	await expect( page.locator( 'tr', { hasText: a.name } ) ).toContainText(
		'8'
	);
	expect( await stockOf( api, a.id ), 'Preview changes nothing.' ).toBe( 10 );

	await page.getByRole( 'button', { name: 'Apply adjustment' } ).click();
	await expect.poll( () => stockOf( api, a.id ) ).toBe( 8 );
	expect( await stockOf( api, b.id ) ).toBe( 17 );

	await openAdmin( page, 'adjustments', { tab: 'history' } );
	const row = page
		.locator( 'tr', { has: page.getByRole( 'button', { name: 'Undo' } ) } )
		.first();
	acceptNextDialog( page );
	await row.getByRole( 'button', { name: 'Undo' } ).click();
	await expect.poll( () => stockOf( api, a.id ) ).toBe( 10 );
	expect( await stockOf( api, b.id ) ).toBe( 20 );
	await expect( row ).toContainText( 'Undone' );

	const undo = ( await ledger( api, { product: [ a.id, b.id ] } ) ).filter(
		( l ) => l.type === 'adjustment_undo'
	);
	expect( undo ).toHaveLength( 2 );
} );

/**
 * Reviewer flow 1 (SPEC 10): a manual stock change on the product screen with
 * a reason, then the line in the Stock Ledger.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, stockOf, ledger } = require( '../utils/store' );
const { openAdmin } = require( '../utils/ui' );

test( '1. manual change with a reason', async ( { page, api } ) => {
	const product = await createProduct( api, { stock: 10 } );

	await page.goto( `/wp-admin/post.php?post=${ product.id }&action=edit` );
	await page.locator( '.inventory_options a' ).click();
	const stock = page.locator( '#_stock' );
	await stock.fill( '8' );
	await stock.dispatchEvent( 'change' );

	// The reason field appears once the quantity changes.
	const reason = page.locator( '#ext-sia-reason' );
	await expect( reason ).toBeVisible();
	await reason.selectOption( { label: 'Damaged' } );
	await page.locator( '#ext-sia-reason-note' ).fill( 'Dropped in E2E' );
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#message' ) ).toBeVisible();

	expect( await stockOf( api, product.id ) ).toBe( 8 );
	const [ line ] = await ledger( api, { product: product.id } );
	expect( line ).toMatchObject( {
		qty_before: 10,
		qty_change: -2,
		qty_after: 8,
		reason: 'Damaged',
		note: 'Dropped in E2E',
	} );
	expect( line.source ).toMatch( /product screen/i );

	await openAdmin( page, 'ledger', { product: product.id } );
	const row = page.locator( 'tr', { hasText: 'Damaged' } ).first();
	await expect( row ).toContainText( product.name );
	await expect( row ).toContainText( '-2' );
	await expect( row ).toContainText( /Product screen/i );
} );

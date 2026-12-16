/**
 * Reviewer flow 6 (SPEC 10): apply an approved count to stock, then undo it.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, stockOf, ledger, unique } = require( '../utils/store' );
const { openAdmin, acceptNextDialog } = require( '../utils/ui' );

test( '6. applying and undoing a count', async ( { page, api } ) => {
	const product = await createProduct( api, { stock: 10 } );
	const count = await api.post(
		'/ext-sia/v1/counts',
		{
			title: `E2E apply ${ unique() }`,
			kind: 'partial',
			scope: { product: [ product.id ] },
			open: true,
		},
		201
	);
	const scan = { code: product.sku, qty: 6, mode: 'set' };
	await api.post( `/ext-sia/v1/counts/${ count.id }/scans`, {
		...scan,
		client_uuid: crypto.randomUUID(),
	} );
	await api.post( `/ext-sia/v1/counts/${ count.id }/finish` );
	await api.post( `/ext-sia/v1/counts/${ count.id }/scans`, {
		...scan,
		client_uuid: crypto.randomUUID(),
	} );
	await api.post( `/ext-sia/v1/counts/${ count.id }/approve`, {
		accept: 'all',
	} );

	await openAdmin( page, 'counts', { count: count.id } );
	await page.getByRole( 'button', { name: 'Apply to stock' } ).click();
	await expect( page.getByText( 'Applied.' ) ).toBeVisible( {
		timeout: 90000,
	} );
	expect( await stockOf( api, product.id ) ).toBe( 6 );
	const [ applied ] = await ledger( api, {
		product: product.id,
		type: 'count',
	} );
	expect( applied.reason ).toBe( 'Count correction' );

	acceptNextDialog( page );
	await page.getByRole( 'button', { name: 'Undo count' } ).click();
	await expect( page.getByText( 'Count undone.' ) ).toBeVisible( {
		timeout: 90000,
	} );
	expect( await stockOf( api, product.id ) ).toBe( 10 );
	expect(
		await ledger( api, { product: product.id, type: 'count_undo' } )
	).toHaveLength( 1 );
} );

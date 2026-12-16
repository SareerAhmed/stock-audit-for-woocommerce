/**
 * Reviewer flow 5 (SPEC 10): finish counting, recount the lines with a
 * difference on the count screen, then accept selected lines on the count page.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, stockOf, unique } = require( '../utils/store' );
const { openAdmin, countQuantity } = require( '../utils/ui' );

test( '5. recount and approval', async ( { page, api } ) => {
	const product = await createProduct( api, { stock: 10 } );
	const count = await api.post(
		'/ext-sia/v1/counts',
		{
			title: `E2E recount ${ unique() }`,
			kind: 'partial',
			scope: { product: [ product.id ] },
			open: true,
		},
		201
	);

	try {
		await page.goto( count.screen_url );
		await countQuantity( page, product.sku, 7 );
		await page.getByRole( 'button', { name: 'Finish counting' } ).click();
		await expect
			.poll(
				async () =>
					( await api.get( `/ext-sia/v1/counts/${ count.id }` ) )
						.status
			)
			.toBe( 'in_review' );

		// The line with a difference is asked for again.
		await page.reload();
		await expect( page.locator( '#ext-sia-count-root' ) ).toContainText(
			'Recount'
		);
		await countQuantity( page, product.sku, 7 );
		await expect
			.poll(
				async () =>
					( await api.get( `/ext-sia/v1/counts/${ count.id }` ) )
						.status
			)
			.toBe( 'awaiting_approval' );

		await openAdmin( page, 'counts', { count: count.id } );
		const row = page.locator( 'tr', { hasText: product.name } );
		await row.getByRole( 'checkbox' ).check();
		await page.getByRole( 'button', { name: 'Accept selected' } ).click();
		await expect
			.poll(
				async () =>
					( await api.get( `/ext-sia/v1/counts/${ count.id }` ) )
						.status
			)
			.toBe( 'approved' );
		expect(
			await stockOf( api, product.id ),
			'Approving does not change stock yet.'
		).toBe( 10 );
	} finally {
		await api.post( `/ext-sia/v1/counts/${ count.id }/cancel` );
	}
} );

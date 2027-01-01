/**
 * The count page on a phone (390x844): a normal wp-admin page (admin bar
 * and menu toggle kept), fits the screen without sideways scrolling, the
 * scan box and counting modes are on screen, and scanning and typing a
 * quantity work (SPEC 7.3).
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, unique } = require( '../utils/store' );
const { scanOnScreen, countQuantity } = require( '../utils/ui' );

test( 'count screen at 390x844', async ( { page, api } ) => {
	const a = await createProduct( api, { stock: 5 } );
	const b = await createProduct( api, { stock: 5 } );
	const count = await api.post(
		'/ext-sia/v1/counts',
		{
			title: `E2E phone ${ unique() }`,
			kind: 'partial',
			scope: { product: [ a.id, b.id ] },
			open: true,
		},
		201
	);

	try {
		await page.goto( count.screen_url );
		expect( page.viewportSize() ).toEqual( { width: 390, height: 844 } );

		const box = page.locator( '#ext-sia-code' );
		await expect( box ).toBeInViewport();
		await expect(
			page.getByRole( 'radio', { name: 'Tally: +1 per scan' } )
		).toBeInViewport();
		await expect(
			page.getByRole( 'radio', { name: 'Quantity: type how many' } )
		).toBeInViewport();
		// A normal admin page: the admin bar and its menu toggle stay.
		await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
		await expect(
			page.locator( '#wp-admin-bar-menu-toggle' )
		).toBeVisible();
		await expect(
			page.getByRole( 'heading', { level: 1, name: count.title } )
		).toBeVisible();

		const sideways = await page.evaluate(
			() =>
				document.documentElement.scrollWidth -
				document.documentElement.clientWidth
		);
		expect( sideways, 'No sideways scrolling.' ).toBeLessThanOrEqual( 0 );

		await page.getByRole( 'radio', { name: 'Tally: +1 per scan' } ).click();
		await scanOnScreen( page, a.sku );
		await scanOnScreen( page, a.sku );
		await countQuantity( page, b.sku, 3 );
		await expect( page.getByText( /Counted \(2\)/ ) ).toBeVisible();

		// Buttons are big enough to tap (WCAG 2.5.8: at least 24x24 CSS px).
		for ( const button of await page
			.locator( '#ext-sia-count-root button:visible' )
			.all() ) {
			const size = await button.boundingBox();
			expect(
				Math.min( size.width, size.height ),
				await button.innerText()
			).toBeGreaterThanOrEqual( 24 );
		}

		const lines = await api.get( `/ext-sia/v1/counts/${ count.id }/lines` );
		expect( lines.find( ( l ) => l.product_id === a.id ).counted_qty ).toBe(
			2
		);
		expect( lines.find( ( l ) => l.product_id === b.id ).counted_qty ).toBe(
			3
		);
	} finally {
		await api.post( `/ext-sia/v1/counts/${ count.id }/cancel` );
	}
} );

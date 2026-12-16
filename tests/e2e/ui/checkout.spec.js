/**
 * Block and classic checkout in the browser: a guest buys three products, and
 * the order screen's "Stock movements" box shows one line per item (SPEC 7.1).
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const { createProduct, ledger } = require( '../utils/store' );
const {
	ADDRESS,
	enableCashOnDelivery,
	classicCheckoutPage,
	stockMovementsBox,
} = require( '../utils/checkout' );

/**
 * Fills the block checkout (store country is used for the address).
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<void>}
 */
async function fillBlockCheckout( page ) {
	await page.getByLabel( 'Email address' ).fill( ADDRESS.email );
	const billing = page
		.locator(
			'#billing, #shipping, .wc-block-checkout__billing-fields, .wc-block-checkout__shipping-fields'
		)
		.first();
	await billing.getByLabel( 'First name' ).fill( ADDRESS.first_name );
	await billing.getByLabel( 'Last name' ).fill( ADDRESS.last_name );
	await billing
		.getByLabel( 'Address', { exact: true } )
		.fill( ADDRESS.address_1 );
	await billing.getByLabel( 'City' ).fill( ADDRESS.city );
	await billing.getByLabel( /ZIP|Postcode|Postal/ ).fill( ADDRESS.postcode );
	await page
		.getByLabel( /Cash on delivery/ )
		.check()
		.catch( () => {} );
}

/**
 * Fills the classic checkout form.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<void>}
 */
async function fillClassicCheckout( page ) {
	for ( const key of [
		'first_name',
		'last_name',
		'address_1',
		'city',
		'postcode',
		'phone',
		'email',
	] ) {
		await page.locator( `#billing_${ key }` ).fill( ADDRESS[ key ] );
	}
	await page
		.locator( '#payment_method_cod' )
		.check()
		.catch( () => {} );
}

for ( const kind of [ 'block', 'classic' ] ) {
	test( `${ kind } checkout: Stock movements box shows one line per item`, async ( {
		api,
		request,
		browser,
		baseURL,
	} ) => {
		await enableCashOnDelivery( api );
		const products = [
			await createProduct( api, { stock: 10, virtual: true } ),
			await createProduct( api, { stock: 10, virtual: true } ),
			await createProduct( api, { stock: 10, virtual: true } ),
		];
		const qty = [ 1, 2, 3 ];

		const context = await browser.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();
		const problems = [];
		page.on( 'pageerror', ( error ) => problems.push( error.message ) );
		page.on(
			'console',
			( m ) => m.type() === 'error' && problems.push( m.text() )
		);
		try {
			for ( let i = 0; i < products.length; i++ ) {
				await page.goto(
					`/?add-to-cart=${ products[ i ].id }&quantity=${ qty[ i ] }`
				);
			}
			if ( kind === 'block' ) {
				await page.goto(
					'/?page_id=' +
						(
							await api.get(
								'/wc/v3/settings/advanced/woocommerce_checkout_page_id'
							)
						).value
				);
				await fillBlockCheckout( page );
				await page
					.getByRole( 'button', { name: /Place order/i } )
					.click();
			} else {
				await page.goto( ( await classicCheckoutPage( api ) ).link );
				await fillClassicCheckout( page );
				await page.locator( '#place_order' ).click();
			}
			await page.waitForURL( /order-received/, { timeout: 60000 } );
			const orderId = Number(
				page.url().match( /order-received[=/](\d+)/ )[ 1 ]
			);

			expect( await ledger( api, { order: orderId } ) ).toHaveLength( 3 );
			const rows = await stockMovementsBox( request, orderId );
			expect( rows ).toHaveLength( 3 );
			products.forEach( ( product, i ) => {
				expect(
					rows.find( ( row ) => row.includes( product.name ) )
				).toContain( `-${ qty[ i ] }` );
			} );
			expect( problems ).toEqual( [] );
		} finally {
			await context.close();
		}
	} );
}

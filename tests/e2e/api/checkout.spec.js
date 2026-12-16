/**
 * Block and classic checkout write exactly one sale line per order item, and
 * the order screen's "Stock movements" box shows one line per item (SPEC 7.1).
 *
 */

const { test, expect, Api } = require( '../utils/fixtures' );
const { createProduct, stockOf, ledger } = require( '../utils/store' );
const {
	enableCashOnDelivery,
	classicCheckoutPage,
	blockCheckout,
	classicCheckout,
	stockMovementsBox,
} = require( '../utils/checkout' );

test.describe( 'Checkout and the Stock movements box', () => {
	// Cash on delivery is switched on for the guest orders and back off after.
	let codWasOn = null;

	test.afterAll( async ( { playwright } ) => {
		if ( false === codWasOn ) {
			const admin = await playwright.request.newContext( {
				baseURL: process.env.WP_BASE_URL || 'http://localhost:8080',
				storageState: 'tests/e2e/.auth/admin.json',
			} );
			await new Api( admin ).put( '/wc/v3/payment_gateways/cod', {
				enabled: false,
			} );
			await admin.dispose();
		}
	} );

	for ( const kind of [ 'block', 'classic' ] ) {
		test( `${ kind } checkout: one line per item`, async ( {
			api,
			request,
			playwright,
			baseURL,
		} ) => {
			const wasOn = await enableCashOnDelivery( api );
			codWasOn = null === codWasOn ? wasOn : codWasOn;
			const products = [
				await createProduct( api, { stock: 10, virtual: true } ),
				await createProduct( api, { stock: 10, virtual: true } ),
				await createProduct( api, { stock: 10, virtual: true } ),
			];
			const items = [
				{ id: products[ 0 ].id, qty: 1 },
				{ id: products[ 1 ].id, qty: 2 },
				{ id: products[ 2 ].id, qty: 3 },
			];

			const guest = await playwright.request.newContext( {
				baseURL,
				storageState: { cookies: [], origins: [] },
			} );
			const orderId =
				kind === 'block'
					? await blockCheckout( guest, items )
					: await classicCheckout(
							guest,
							items,
							( await classicCheckoutPage( api ) ).link
					  );
			await guest.dispose();

			for ( const item of items ) {
				expect( await stockOf( api, item.id ) ).toBe( 10 - item.qty );
			}
			const lines = await ledger( api, { order: orderId } );
			expect(
				lines,
				'Exactly one ledger line per order item.'
			).toHaveLength( 3 );
			for ( const item of items ) {
				const mine = lines.filter( ( l ) => l.product_id === item.id );
				expect( mine ).toHaveLength( 1 );
				expect( mine[ 0 ] ).toMatchObject( {
					type: 'sale',
					qty_change: -item.qty,
					qty_after: 10 - item.qty,
				} );
			}

			const rows = await stockMovementsBox( request, orderId );
			expect( rows, 'The box shows one line per item.' ).toHaveLength(
				3
			);
			products.forEach( ( product, i ) => {
				expect(
					rows.filter( ( row ) => row.includes( product.name ) )
				).toHaveLength( 1 );
				expect(
					rows.find( ( row ) => row.includes( product.name ) )
				).toContain( `-${ items[ i ].qty }` );
			} );
		} );
	}
} );

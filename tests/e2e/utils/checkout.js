/**
 * Checkout helpers: a guest places an order through the block checkout (the
 * Store API it calls) or the classic checkout form, and the order screen's
 * "Stock movements" box is read back as the administrator.
 *
 */

const ADDRESS = {
	first_name: 'Erin',
	last_name: 'Tester',
	address_1: '1 Test Street',
	city: 'Los Angeles',
	state: 'CA',
	postcode: '90001',
	country: 'US',
	email: 'e2e-buyer@example.com',
	phone: '5555550100',
};

/**
 * Makes sure Cash on delivery is on, so a guest can check out.
 *
 * @param {import('./fixtures').Api} api REST client (administrator).
 * @return {Promise<boolean>} Whether it was on before (to restore it).
 */
async function enableCashOnDelivery( api ) {
	const gateway = await api.get( '/wc/v3/payment_gateways/cod' );
	if ( ! gateway.enabled ) {
		await api.put( '/wc/v3/payment_gateways/cod', { enabled: true } );
	}
	return gateway.enabled;
}

/**
 * A page with the classic checkout shortcode, created once per run.
 *
 * @param {import('./fixtures').Api} api REST client (administrator).
 * @return {Promise<Object>} Page.
 */
async function classicCheckoutPage( api ) {
	const found = await api.get( '/wp/v2/pages', {
		slug: 'ext-sia-e2e-classic-checkout',
		status: 'publish',
	} );
	if ( found.length ) {
		return found[ 0 ];
	}
	return api.post(
		'/wp/v2/pages',
		{
			title: 'E2E classic checkout',
			slug: 'ext-sia-e2e-classic-checkout',
			status: 'publish',
			content:
				'<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
		},
		201
	);
}

/**
 * Block checkout: the requests the Cart and Checkout blocks send.
 *
 * @param {import('@playwright/test').APIRequestContext} guest Context without cookies.
 * @param {Array<{id: number, qty: number}>}             items Products and quantities.
 * @return {Promise<number>} Order id.
 */
async function blockCheckout( guest, items ) {
	const cart = await guest.get( '/?rest_route=/wc/store/v1/cart' );
	let nonce = cart.headers().nonce;
	for ( const item of items ) {
		const added = await guest.post(
			'/?rest_route=/wc/store/v1/cart/add-item',
			{
				headers: { Nonce: nonce },
				data: { id: item.id, quantity: item.qty },
			}
		);
		if ( ! added.ok() ) {
			throw new Error(
				`Add to cart failed: ${ added.status() } ${ await added.text() }`
			);
		}
		nonce = added.headers().nonce || nonce;
	}
	const response = await guest.post( '/?rest_route=/wc/store/v1/checkout', {
		headers: { Nonce: nonce },
		data: {
			billing_address: ADDRESS,
			shipping_address: ADDRESS,
			payment_method: 'cod',
		},
	} );
	const body = await response.json();
	if ( ! response.ok() || ! body.order_id ) {
		throw new Error(
			`Block checkout failed: ${ response.status() } ${ JSON.stringify(
				body
			).slice( 0, 500 ) }`
		);
	}
	return body.order_id;
}

/**
 * Classic checkout: add to cart, open the shortcode checkout page, send its form.
 *
 * @param {import('@playwright/test').APIRequestContext} guest Context without cookies.
 * @param {Array<{id: number, qty: number}>}             items Products and quantities.
 * @param {string}                                       url   Classic checkout page URL.
 * @return {Promise<number>} Order id.
 */
async function classicCheckout( guest, items, url ) {
	for ( const item of items ) {
		await guest.get( `/?add-to-cart=${ item.id }&quantity=${ item.qty }` );
	}
	const html = await ( await guest.get( url ) ).text();
	const nonce = html.match(
		/name="woocommerce-process-checkout-nonce" value="([^"]+)"/
	);
	if ( ! nonce ) {
		throw new Error(
			'The classic checkout form has no nonce: is the cart empty?'
		);
	}
	const form = {
		payment_method: 'cod',
		'woocommerce-process-checkout-nonce': nonce[ 1 ],
		_wp_http_referer: new URL( url ).pathname,
	};
	for ( const [ key, value ] of Object.entries( ADDRESS ) ) {
		form[ `billing_${ key }` ] = value;
	}
	const response = await guest.post( '/?wc-ajax=checkout', { form } );
	const body = await response.json();
	const id =
		body.result === 'success' &&
		( body.redirect || '' ).match( /order-received[=/](\d+)/ );
	if ( ! id ) {
		throw new Error(
			`Classic checkout failed: ${ JSON.stringify( body ).slice(
				0,
				500
			) }`
		);
	}
	return Number( id[ 1 ] );
}

/**
 * Rows of the "Stock movements" box on the order edit screen, HPOS or not.
 *
 * @param {import('@playwright/test').APIRequestContext} admin   Signed-in administrator.
 * @param {number}                                       orderId Order.
 * @return {Promise<string[]>} One text per row.
 */
async function stockMovementsBox( admin, orderId ) {
	for ( const url of [
		`/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }`,
		`/wp-admin/post.php?post=${ orderId }&action=edit`,
	] ) {
		const html = await ( await admin.get( url ) ).text();
		const start = html.indexOf( 'id="ext-sia-stock-movements"' );
		if ( start < 0 ) {
			continue;
		}
		const box = html.slice( start, html.indexOf( '</table>', start ) );
		const body = box.slice( box.indexOf( '<tbody' ) );
		return [ ...body.matchAll( /<tr[\s>][\s\S]*?<\/tr>/g ) ].map( ( m ) =>
			m[ 0 ]
				.replace( /<[^>]+>/g, ' ' )
				.replace( /\s+/g, ' ' )
				.trim()
		);
	}
	throw new Error(
		`No "Stock movements" box on the screen of order ${ orderId }.`
	);
}

module.exports = {
	ADDRESS,
	enableCashOnDelivery,
	classicCheckoutPage,
	blockCheckout,
	classicCheckout,
	stockMovementsBox,
};

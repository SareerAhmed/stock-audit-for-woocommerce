/**
 * Store helpers for the end-to-end tests: products, ledger lines, polling.
 * Everything goes through the REST API as the administrator.
 *
 */

let counter = 0;

/**
 * A suffix that is unique for this run, for names and SKUs.
 *
 * @return {string} Suffix.
 */
function unique() {
	counter++;
	return `${ Date.now().toString( 36 ) }${ counter }`.toUpperCase();
}

/**
 * Creates a simple product that tracks stock.
 *
 * @param {import('./fixtures').Api} api   REST client.
 * @param {Object}                   props { name, sku, stock, price, virtual }.
 * @return {Promise<Object>} WooCommerce product.
 */
async function createProduct( api, props = {} ) {
	const id = unique();
	return api.post( '/wc/v3/products', {
		name: props.name || `E2E product ${ id }`,
		sku: props.sku || `E2E-${ id }`,
		type: 'simple',
		status: 'publish',
		regular_price: String( props.price ?? '12.00' ),
		manage_stock: true,
		stock_quantity: props.stock ?? 10,
		// Virtual: no shipping zone is needed to check out.
		virtual: props.virtual ?? false,
	} );
}

/**
 * Current stock of a product, read from WooCommerce.
 *
 * @param {import('./fixtures').Api} api REST client.
 * @param {number}                   id  Product id.
 * @return {Promise<number>} Stock.
 */
async function stockOf( api, id ) {
	return ( await api.get( `/wc/v3/products/${ id }` ) ).stock_quantity;
}

/**
 * Ledger lines, newest first.
 *
 * @param {import('./fixtures').Api} api    REST client.
 * @param {Object}                   params Ledger filters (product, order, type ...).
 * @return {Promise<Object[]>} Lines.
 */
async function ledger( api, params ) {
	return (
		await api.get( '/ext-sia/v1/ledger', { per_page: 100, ...params } )
	).lines;
}

/**
 * Calls `fn` until it returns something truthy, or fails after `timeout` ms.
 *
 * @param {Function} fn      Async check.
 * @param {string}   what    What is awaited, for the error.
 * @param {number}   timeout Milliseconds.
 * @return {Promise<any>} The truthy value.
 */
async function waitFor( fn, what, timeout = 90000 ) {
	const end = Date.now() + timeout;
	let last;
	while ( Date.now() < end ) {
		last = await fn();
		if ( last ) {
			return last;
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 1000 ) );
	}
	throw new Error( `Timed out waiting for ${ what }.` );
}

/**
 * Runs due background jobs (Action Scheduler) by loading a page, which
 * triggers WP-Cron and the Action Scheduler queue runner.
 *
 * @param {import('@playwright/test').APIRequestContext} request Request context.
 * @return {Promise<void>}
 */
async function nudgeBackgroundJobs( request ) {
	await request.get( '/wp-cron.php?doing_wp_cron' );
}

module.exports = {
	unique,
	createProduct,
	stockOf,
	ledger,
	waitFor,
	nudgeBackgroundJobs,
};

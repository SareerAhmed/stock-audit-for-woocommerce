/**
 * Browser helpers for the end-to-end tests.
 *
 */

/**
 * Opens one of the plugin's admin pages.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          slug   Page slug without the prefix, e.g. 'ledger'.
 * @param {Object}                          params More query arguments (tab, count ...).
 * @return {Promise<void>}
 */
async function openAdmin( page, slug, params = {} ) {
	const query = new URLSearchParams( {
		page: `ext-sia-${ slug }`,
		...params,
	} );
	await page.goto( `/wp-admin/admin.php?${ query.toString() }` );
	// The React app replaces the "Loading…" text when it has mounted.
	await page
		.locator( '.ext-sia-app__loading' )
		.waitFor( { state: 'detached' } );
}

/**
 * Accepts the next confirm() dialog the page opens (undo asks first).
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {void}
 */
function acceptNextDialog( page ) {
	page.once( 'dialog', ( dialog ) => dialog.accept() );
}

/**
 * Signs in through the WordPress login form.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          login    User name.
 * @param {string}                          password Password.
 * @return {Promise<void>}
 */
async function logIn( page, login, password ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( login );
	await page.locator( '#user_pass' ).fill( password );
	await page.locator( '#wp-submit' ).click();
	await page.waitForURL( /wp-admin/ );
}

/**
 * Scans a code on the count screen (types it into the scan box and presses Enter,
 * as a USB or Bluetooth scanner does).
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          code SKU or barcode.
 * @return {Promise<void>}
 */
async function scanOnScreen( page, code ) {
	const box = page.locator( '#ext-sia-code' );
	await box.fill( code );
	await box.press( 'Enter' );
	await page.waitForResponse(
		( r ) => r.url().includes( '/scans' ) && r.request().method() === 'POST'
	);
}

/**
 * Types a quantity in the count screen's "How many?" sheet and saves.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          code SKU.
 * @param {number}                          qty  Quantity.
 * @return {Promise<void>}
 */
async function countQuantity( page, code, qty ) {
	await page
		.getByRole( 'radio', { name: 'Quantity: type how many' } )
		.click();
	await page.locator( '#ext-sia-code' ).fill( code );
	await page.locator( '#ext-sia-code' ).press( 'Enter' );
	const sheet = page.getByRole( 'dialog', { name: 'How many?' } );
	await sheet
		.getByLabel( 'How many are on the shelf?' )
		.fill( String( qty ) );
	const saved = page.waitForResponse(
		( r ) => r.url().includes( '/scans' ) && r.request().method() === 'POST'
	);
	await sheet.getByRole( 'button', { name: 'Save' } ).click();
	await saved;
}

module.exports = {
	openAdmin,
	acceptNextDialog,
	logIn,
	scanOnScreen,
	countQuantity,
};

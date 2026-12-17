/**
 * Reviewer flow 8 (SPEC 10): the period report for this month, exported as
 * CSV, Excel and PDF from the Export menu. Files are built in the background
 * and download when ready.
 *
 */

const fs = require( 'fs' );
const { test, expect } = require( '../utils/fixtures' );
const { createProduct, nudgeBackgroundJobs } = require( '../utils/store' );
const { openAdmin } = require( '../utils/ui' );

test( '8. period report export', async ( { page, api, request } ) => {
	await createProduct( api, { stock: 4 } );
	await openAdmin( page, 'reports', { tab: 'period' } );
	await expect( page.locator( '.ext-sia-page' ) ).toContainText( 'Opening' );
	await expect( page.locator( '.ext-sia-page' ) ).toContainText( 'Closing' );

	const magic = { CSV: null, Excel: 'PK', PDF: '%PDF' };
	for ( const label of Object.keys( magic ) ) {
		const download = page.waitForEvent( 'download', { timeout: 90000 } );
		// The formats sit in the Export menu.
		await page.locator( '.ext-sia-export summary' ).first().click();
		await page
			.getByRole( 'button', { name: label, exact: true } )
			.first()
			.click();
		// Background jobs run on the next request to the site.
		const nudging = setInterval(
			() => nudgeBackgroundJobs( request ).catch( () => {} ),
			3000
		);
		const file = await download.finally( () => clearInterval( nudging ) );
		const bytes = fs.readFileSync( await file.path() );
		if ( magic[ label ] ) {
			expect(
				bytes.subarray( 0, magic[ label ].length ).toString( 'latin1' )
			).toBe( magic[ label ] );
		} else {
			expect(
				bytes.toString( 'utf8' ).split( '\n' ).length
			).toBeGreaterThan( 1 );
		}
	}

	// Also listed under Stock Audit Tools → Your exports.
	await openAdmin( page, 'tools' );
	await expect( page.getByText( 'Your exports' ) ).toBeVisible();
	await expect(
		page.locator( 'a[href*="ext_sia_export_download"]' ).first()
	).toBeVisible();
} );

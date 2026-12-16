/**
 * Shared fixtures for the end-to-end tests.
 *
 * - `api`: REST calls as the signed-in administrator (cookie + REST nonce),
 *   through `?rest_route=` so that plain permalinks work too.
 * - `page`: fails the test on any browser console error, uncaught page error,
 *   or PHP notice, warning, deprecation or fatal error printed into a page.
 * - PHP log (automatic): when EXT_SIA_E2E_DEBUG_LOG names the site's debug.log,
 *   fails the test on any PHP notice, warning, deprecation or fatal error
 *   written to it while the test ran (also for tests that use no browser).
 *
 */

const fs = require( 'fs' );
const base = require( '@playwright/test' );

/*
 * Messages that come from the test site having no internet, not from the
 * plugin: WordPress core warns when its own update and translation checks
 * cannot reach WordPress.org. Nothing else is ignored.
 */
const OFFLINE_ONLY =
	/(wp_update_plugins|wp_update_themes|plugins_api|themes_api|translations_api|wp_version_check)\(\): An unexpected error occurred/;

const PHP_PROBLEM =
	/PHP (Notice|Warning|Deprecated|Fatal error|Parse error|Recoverable fatal error)/;
const PHP_IN_PAGE =
	/<b>(Notice|Warning|Deprecated|Fatal error|Parse error)<\/b>:/;

/**
 * REST client for one test.
 */
class Api {
	/**
	 * @param {import('@playwright/test').APIRequestContext} request Signed-in request context.
	 */
	constructor( request ) {
		this.request = request;
		this.nonce = null;
	}

	async headers() {
		if ( ! this.nonce ) {
			const response = await this.request.get(
				'/wp-admin/admin-ajax.php?action=rest-nonce'
			);
			this.nonce = ( await response.text() ).trim();
			if ( ! /^[a-f0-9]{10}$/.test( this.nonce ) ) {
				throw new Error(
					`No REST nonce (got "${ this.nonce.slice(
						0,
						80
					) }"): is the administrator signed in?`
				);
			}
		}
		return { 'X-WP-Nonce': this.nonce };
	}

	url( route, params = {} ) {
		const query = new URLSearchParams( { rest_route: route } );
		for ( const [ key, value ] of Object.entries( params ) ) {
			if ( Array.isArray( value ) ) {
				value.forEach( ( v ) =>
					query.append( `${ key }[]`, String( v ) )
				);
			} else if ( value !== undefined && value !== null ) {
				query.append( key, String( value ) );
			}
		}
		return `/?${ query.toString() }`;
	}

	/**
	 * One REST call. Throws on an unexpected status, with the response body.
	 *
	 * @param {string} method HTTP method.
	 * @param {string} route  Route, e.g. /ext-sia/v1/ledger.
	 * @param {Object} opts   { params, data, status } (status: expected, default any 2xx).
	 * @return {Promise<any>} Decoded JSON body.
	 */
	async call( method, route, opts = {} ) {
		const response = await this.request.fetch(
			this.url( route, opts.params ),
			{
				method,
				headers: await this.headers(),
				data: opts.data,
			}
		);
		const text = await response.text();
		const ok = opts.status
			? response.status() === opts.status
			: response.ok();
		if ( ! ok ) {
			throw new Error(
				`${ method } ${ route } returned ${ response.status() }: ${ text.slice(
					0,
					500
				) }`
			);
		}
		return text ? JSON.parse( text ) : null;
	}

	get( route, params, status ) {
		return this.call( 'GET', route, { params, status } );
	}

	post( route, data, status ) {
		return this.call( 'POST', route, { data, status } );
	}

	put( route, data, status ) {
		return this.call( 'PUT', route, { data, status } );
	}

	del( route, params, status ) {
		return this.call( 'DELETE', route, { params, status } );
	}
}

/**
 * Lines of the PHP log written after `offset`.
 *
 * @param {string} file   Log path.
 * @param {number} offset Byte offset.
 * @return {string[]} Problem lines.
 */
function phpProblemsSince( file, offset ) {
	if ( ! fs.existsSync( file ) ) {
		return [];
	}
	const size = fs.statSync( file ).size;
	if ( size <= offset ) {
		return [];
	}
	const fd = fs.openSync( file, 'r' );
	const buffer = Buffer.alloc( size - offset );
	fs.readSync( fd, buffer, 0, buffer.length, offset );
	fs.closeSync( fd );
	return buffer
		.toString( 'utf8' )
		.split( '\n' )
		.filter(
			( line ) => PHP_PROBLEM.test( line ) && ! OFFLINE_ONLY.test( line )
		);
}

/**
 * Signs in a user in a new request context.
 *
 * @param {import('@playwright/test').APIRequest} apiRequest Playwright's request factory.
 * @param {string}                                baseURL    Site.
 * @param {string}                                login      User name.
 * @param {string}                                password   Password.
 * @return {Promise<import('@playwright/test').APIRequestContext>} Signed-in context.
 */
async function signIn( apiRequest, baseURL, login, password ) {
	const context = await apiRequest.newContext( {
		baseURL,
		storageState: { cookies: [], origins: [] },
	} );
	await context.get( '/wp-login.php' );
	await context.post( '/wp-login.php', {
		form: {
			log: login,
			pwd: password,
			'wp-submit': 'Log In',
			testcookie: '1',
		},
		maxRedirects: 0,
	} );
	return context;
}

const test = base.test.extend( {
	api: async ( { request }, use ) => {
		await use( new Api( request ) );
	},

	/*
	 * A Stock Counter (only the count capability), signed in. The user is
	 * deleted after the test, so none is left on the site.
	 */
	counter: async ( { api, playwright, baseURL }, use ) => {
		const name = `e2e_counter_${ Date.now().toString( 36 ) }`;
		const password = `E2e-${ Math.random().toString( 36 ).slice( 2 ) }-Pw!`;
		const user = await api.post(
			'/wp/v2/users',
			{
				username: name,
				email: `${ name }@example.com`,
				password,
				roles: [ 'ext_sia_stock_counter' ],
			},
			201
		);
		const context = await signIn(
			playwright.request,
			baseURL,
			name,
			password
		);
		try {
			await use( {
				id: user.id,
				login: name,
				password,
				api: new Api( context ),
			} );
		} finally {
			await context.dispose();
			const me = await api.get( '/wp/v2/users/me' );
			await api.del( `/wp/v2/users/${ user.id }`, {
				force: true,
				reassign: me.id,
			} );
		}
	},

	phpLog: [
		async ( {}, use ) => {
			const file = process.env.EXT_SIA_E2E_DEBUG_LOG;
			const offset =
				file && fs.existsSync( file ) ? fs.statSync( file ).size : 0;
			await use( file || null );
			if ( file ) {
				// Background jobs and page requests may still be writing.
				await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
				base.expect(
					phpProblemsSince( file, offset ),
					'PHP notices, warnings or errors while the test ran'
				).toEqual( [] );
			}
		},
		{ auto: true },
	],

	page: async ( { page }, use ) => {
		const problems = [];
		page.on( 'console', ( message ) => {
			if ( message.type() === 'error' ) {
				problems.push(
					`console: ${ message.text() } (${ message.location().url })`
				);
			}
		} );
		page.on( 'pageerror', ( error ) =>
			problems.push( `page error: ${ error.message }` )
		);
		page.on( 'response', async ( response ) => {
			if ( response.request().resourceType() !== 'document' ) {
				return;
			}
			const body = await response.text().catch( () => '' );
			const found = body.match( PHP_IN_PAGE );
			if ( found ) {
				problems.push(
					`PHP ${ found[ 1 ] } printed in ${ response.url() }`
				);
			}
		} );
		await use( page );
		base.expect(
			problems,
			'console errors, page errors or PHP notices'
		).toEqual( [] );
	},
} );

module.exports = { test, expect: base.expect, Api, signIn };

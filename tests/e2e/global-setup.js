/**
 * Signs in as the administrator once and saves the cookies for every test.
 * Uses an HTTP request, not a browser, so the api project runs without one.
 *
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { request } = require( '@playwright/test' );

module.exports = async ( config ) => {
	const { baseURL } = config.projects[ 0 ].use;
	const file = path.join( __dirname, '.auth', 'admin.json' );
	fs.mkdirSync( path.dirname( file ), { recursive: true } );

	const context = await request.newContext( { baseURL } );
	// WordPress refuses a sign-in without its test cookie.
	await context.get( '/wp-login.php' );
	const response = await context.post( '/wp-login.php', {
		form: {
			log: process.env.WP_USERNAME || 'admin',
			pwd: process.env.WP_PASSWORD || 'admin',
			'wp-submit': 'Log In',
			redirect_to: `${ baseURL }/wp-admin/`,
			testcookie: '1',
		},
	} );
	const cookies = ( await context.storageState() ).cookies;
	if (
		! response.ok() ||
		! cookies.some( ( c ) => c.name.startsWith( 'wordpress_logged_in_' ) )
	) {
		throw new Error(
			`Could not sign in to ${ baseURL } (HTTP ${ response.status() }). Check WP_USERNAME and WP_PASSWORD.`
		);
	}
	await context.storageState( { path: file } );
	await context.dispose();
};

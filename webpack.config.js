/**
 * Build config (BUILD-PLAN N1): @wordpress/scripts defaults, with the React
 * sources in view/adminhtml/web/src/ and the bundles in view/adminhtml/web/build/.
 */
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		// Not "admin": WP-CLI's make-json treats a file ending in "min.js" as
		// minified and writes its translations for a file that does not exist.
		'admin-app': path.resolve(
			__dirname,
			'view/adminhtml/web/src/admin/index.js'
		),
		count: path.resolve(
			__dirname,
			'view/adminhtml/web/src/count/index.js'
		),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'view/adminhtml/web/build' ),
	},
};

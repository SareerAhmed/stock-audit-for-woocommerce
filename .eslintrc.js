/**
 * ESLint: WordPress rules (@wordpress/eslint-plugin) for all plugin JS and React.
 * Development only; not shipped.
 */
module.exports = {
	root: true,
	extends: [ 'plugin:@wordpress/eslint-plugin/recommended' ],
	env: {
		browser: true,
	},
	overrides: [
		{
			// Plain scripts enqueued without a build step on classic admin screens; they run on WordPress's jQuery.
			files: [ 'view/adminhtml/web/js/**/*.js' ],
			env: {
				jquery: true,
			},
		},
	],
};

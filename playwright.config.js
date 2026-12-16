/**
 * Playwright end-to-end tests (SPEC 10 and 13): the 8 reviewer flows, the
 * "Stock movements" box after block and classic checkout, and the count screen
 * on a phone. Development only; not shipped (see .distignore).
 *
 * Projects:
 * - api:      the flows over HTTP (REST, Store API, classic checkout). Needs no
 *             browser, so it also runs where browsers cannot be installed.
 * - chromium: the same flows through the admin screens.
 * - mobile:   the count screen at 390x844.
 *
 * Settings (environment):
 * - WP_BASE_URL         Test site, default http://localhost:8080.
 * - WP_USERNAME / WP_PASSWORD  Administrator, default admin / admin.
 * - EXT_SIA_E2E_DEBUG_LOG Path of the site's debug.log (WP_DEBUG_LOG on); when set,
 *                       a test fails on any PHP notice, warning, deprecation or
 *                       fatal error written while it ran.
 *
 * Run: `npx playwright install chromium` once, then `npm run test:e2e`
 * (or `npm run test:e2e -- --project=api`).
 *
 */

const { defineConfig, devices } = require( '@playwright/test' );

const baseURL = process.env.WP_BASE_URL || 'http://localhost:8080';

module.exports = defineConfig( {
	testDir: './tests/e2e',
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	// The flows change shared stock and settings on one site: one worker.
	workers: 1,
	fullyParallel: false,
	forbidOnly: !! process.env.CI,
	retries: 0,
	timeout: 120 * 1000,
	expect: { timeout: 15 * 1000 },
	reporter: process.env.CI
		? [ [ 'list' ], [ 'html', { open: 'never' } ] ]
		: 'list',
	use: {
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			name: 'api',
			testMatch: 'api/**/*.spec.js',
		},
		{
			name: 'chromium',
			testMatch: 'ui/**/*.spec.js',
			testIgnore: 'ui/count-screen-mobile.spec.js',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			name: 'mobile',
			testMatch: 'ui/count-screen-mobile.spec.js',
			use: {
				...devices[ 'Pixel 7' ],
				browserName: 'chromium',
				viewport: { width: 390, height: 844 },
			},
		},
	],
} );

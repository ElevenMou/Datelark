/**
 * Playwright config for browser tests.
 *
 * Reuses the @wordpress/scripts defaults (admin login, artifacts, retries on CI)
 * and points them at the tests site from .wp-env.test.json on port 8889.
 */
const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( '@wordpress/scripts/config/playwright.config.js' );

module.exports = defineConfig( {
	...baseConfig,
	testDir: './tests/e2e',
	webServer: {
		...baseConfig.webServer,
		command: 'npm run test:env',
		port: 8889,
	},
} );

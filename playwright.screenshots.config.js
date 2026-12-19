/**
 * Playwright config for the wordpress.org store screenshots.
 *
 * Run with `npm run screenshots`. Kept apart from the browser tests (and out
 * of CI) because it writes images to .wordpress-org/ instead of checking
 * anything.
 */
const { defineConfig } = require( '@playwright/test' );
const baseConfig = require( './playwright.config.js' );

module.exports = defineConfig( {
	...baseConfig,
	testDir: './tests/screenshots',
	retries: 0,
	workers: 1,
} );

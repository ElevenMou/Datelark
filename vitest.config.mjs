import { defineConfig } from 'vitest/config';

export default defineConfig( {
	test: {
		// Only unit tests: Playwright owns tests/e2e.
		include: [ 'tests/js/**/*.test.js' ],
		environment: 'node',
	},
} );

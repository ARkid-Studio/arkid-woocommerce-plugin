const { defineConfig, devices } = require('@playwright/test');

/**
 * Playwright config for the specs that write to the LIVE ARkid API.
 *
 * Kept apart from playwright.config.js on purpose. The main suite stubs ARkid
 * and never leaves the machine; these specs install no stub and the plugin's
 * own requests go out, so they need the network and ARKID_API_KEY, which must be
 * ARkid's public fixture test key (the setup refuses any other: ARkid answers
 * that key from fixtures and stores nothing, which is what makes a spec that
 * creates and changes viewers safe to run).
 *
 *   ARKID_API_KEY=… npm run test:e2e:live
 */
module.exports = defineConfig({
	testDir: './tests/e2e/live',
	testMatch: /\.spec\.js/,
	globalSetup: require.resolve('./tests/e2e/live/global-setup.js'),
	globalTeardown: require.resolve('./tests/e2e/live/global-teardown.js'),
	outputDir: './tests/_output/e2e-live',
	timeout: 90_000,
	expect: { timeout: 15_000 },
	workers: 1,
	fullyParallel: false,
	retries: 0,
	reporter: [['list']],
	use: {
		...devices['Desktop Chrome'],
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8888',
		storageState: 'tests/e2e/.auth/live-admin.json',
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		actionTimeout: 15_000,
	},
});

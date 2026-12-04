const { test, expect } = require('@playwright/test');
const { getApiKey, getSetting, setApiKey, wp } = require('../helpers');

const CONNECTORS = '/wp-admin/options-connectors.php';
const SETTINGS_URL =
	'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link';
const SETTINGS_OPTION = 'woocommerce_arkid-catalogue-link_settings';

/**
 * Settings → Connectors: where WordPress keeps the API key.
 *
 * The plugin registers one connector, and the screen is WordPress's own: a card
 * with a field for the key, that saves it over REST and gives back a masked
 * value. These specs drive that screen with the real WordPress of the site, and
 * then look at what the plugin does with the key it saved: the integration
 * screen says where it is kept, and the API stub answers `bad-key` with the 403
 * that ARkid answers a wrong key with.
 *
 * Runs under the block-theme project only (see playwright.config.js).
 */
const card = (page) => page.locator('.connector-item--arkid-catalogue-link');

/**
 * Type a key into the open card and save it.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          key
 * @return {Promise<import('@playwright/test').Response>} What WordPress answered.
 */
async function saveKey(page, key) {
	const item = card(page);
	await item.getByLabel('API Key').fill(key);

	const [response] = await Promise.all([
		page.waitForResponse(
			(r) =>
				r.url().includes('/wp/v2/settings') &&
				r.request().method() === 'POST'
		),
		item.getByRole('button', { name: 'Save' }).click(),
	]);

	return response;
}

test.describe('Settings → Connectors', () => {
	let original;

	test.beforeEach(() => {
		original = getApiKey();
		setApiKey(null);
	});

	test.afterEach(() => {
		setApiKey(original);
		wp([
			'eval',
			`$o = get_option( '${SETTINGS_OPTION}', array() ); unset( $o['api_key'] ); update_option( '${SETTINGS_OPTION}', $o );`,
		]);
	});

	test('lists ARkid with a field for the API key', async ({ page }) => {
		await page.goto(CONNECTORS);

		const item = card(page);
		await expect(
			item.getByRole('heading', { name: 'ARkid', exact: true })
		).toBeVisible();
		await expect(
			item.getByText(
				'Shows the 3D and AR viewers of your ARkid catalogue on your product pages.'
			)
		).toBeVisible();

		await item.getByRole('button', { name: 'Set up' }).click();

		await expect(item.getByLabel('API Key')).toBeVisible();
		await expect(
			item.getByRole('link', { name: /catalogue\.arkid\.app/ })
		).toHaveAttribute(
			'href',
			'https://catalogue.arkid.app/settings/developer'
		);
	});

	test('saves the key, which is then the key of the plugin and is never given back', async ({
		page,
	}) => {
		await page.goto(CONNECTORS);
		await card(page).getByRole('button', { name: 'Set up' }).click();

		const response = await saveKey(page, 'e2e-key-from-connectors');

		expect(response.status()).toBe(200);
		expect(await response.text()).not.toContain('e2e-key-from-connectors');
		expect(getApiKey()).toBe('e2e-key-from-connectors');
		await expect(card(page).getByText('Connected')).toBeVisible();

		await page.reload();
		await expect(card(page).getByText('Connected')).toBeVisible();
		expect(await page.content()).not.toContain('e2e-key-from-connectors');
	});

	test('a key that ARkid rejects, and one it accepts, are both told on the integration screen', async ({
		page,
	}) => {
		await page.goto(CONNECTORS);
		await card(page).getByRole('button', { name: 'Set up' }).click();
		await saveKey(page, 'bad-key');

		await page.goto(SETTINGS_URL);
		await expect(
			page.locator('.arkid-catalogue-link__connection')
		).toHaveAttribute('data-status', 'rejected');
		await expect(
			page.locator('#woocommerce_arkid-catalogue-link_arkid_key')
		).toHaveAttribute('data-source', 'connector');

		await page.goto(CONNECTORS);
		await card(page).getByRole('button', { name: 'Edit' }).click();
		await card(page)
			.getByRole('button', { name: 'Remove and replace' })
			.click();
		await saveKey(page, 'e2e-key');

		await page.goto(SETTINGS_URL);
		await expect(
			page.locator('.arkid-catalogue-link__connection')
		).toHaveAttribute('data-status', 'connected');
	});

	test('removing the key leaves the plugin without one', async ({ page }) => {
		setApiKey('e2e-key');

		await page.goto(CONNECTORS);
		await card(page).getByRole('button', { name: 'Edit' }).click();
		await card(page)
			.getByRole('button', { name: 'Remove and replace' })
			.click();

		// WordPress removes the key at once, and the card asks for a new one.
		await expect.poll(() => getApiKey()).toBe('');
		await expect(card(page).getByLabel('API Key')).toBeVisible();
		await page.goto(SETTINGS_URL);
		await expect(
			page.locator('.arkid-catalogue-link__connection')
		).toHaveAttribute('data-status', 'missing');
		await expect(
			page.locator('#woocommerce_arkid-catalogue-link_arkid_key')
		).toHaveAttribute('data-source', 'none');
	});

	/**
	 * A site that had stored its key among the integration settings still works
	 * until the key is saved here, and then the old copy is gone for good: "Remove"
	 * must not bring it back.
	 */
	test('a key that an earlier build kept is used until one is saved, and then gone', async ({
		page,
	}) => {
		wp([
			'eval',
			`$o = get_option( '${SETTINGS_OPTION}', array() ); $o['api_key'] = 'e2e-key'; update_option( '${SETTINGS_OPTION}', $o );`,
		]);

		await page.goto(SETTINGS_URL);
		await expect(
			page.locator('#woocommerce_arkid-catalogue-link_arkid_key')
		).toHaveAttribute('data-source', 'legacy');
		await expect(
			page.locator('.arkid-catalogue-link__connection')
		).toHaveAttribute('data-status', 'connected');

		await page.goto(CONNECTORS);
		await card(page).getByRole('button', { name: 'Set up' }).click();
		await saveKey(page, 'e2e-key');

		expect(getSetting('api_key')).toBeUndefined();
		await page.goto(SETTINGS_URL);
		await expect(
			page.locator('#woocommerce_arkid-catalogue-link_arkid_key')
		).toHaveAttribute('data-source', 'connector');
	});
});

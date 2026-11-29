const { test, expect } = require('@playwright/test');
const { clearPosition, getSetting, wp } = require('../helpers');

const SETTINGS_URL =
	'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link';

// WooCommerce derives field ids from `woocommerce_<integration id>_<field>`.
const FIELD = {
	apiKey: '#woocommerce_arkid-catalogue-link_api_key',
	position: '#woocommerce_arkid-catalogue-link_default_position',
	buttonText: '#woocommerce_arkid-catalogue-link_button_text',
	buttonStyle: '#woocommerce_arkid-catalogue-link_button_style',
	consent: '#woocommerce_arkid-catalogue-link_require_consent',
	pageAddress: '#woocommerce_arkid-catalogue-link_fill_embedder_url',
};

/**
 * The integration settings screen.
 *
 * These settings decide what every product display page renders, so a screen
 * that silently fails to persist is indistinguishable from a rendering bug —
 * and the API key in particular is the one field a merchant is guaranteed to
 * touch during onboarding.
 *
 * Runs under the block-theme project only; playwright.config.js narrows the
 * classic project to the front-end specs, because the admin does not vary with
 * the storefront theme.
 */
/**
 * Type a key and save it.
 *
 * WooCommerce keeps "Save changes" disabled until the form says it changed, and
 * `fill()` sends `input` but not `change`, which only comes with a blur. The
 * page's script may not be listening yet when the field is filled right after a
 * save, so the event is sent again until the button is enabled.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          key
 */
async function saveKey(page, key) {
	const field = page.locator(FIELD.apiKey);
	const save = page
		.locator('button[name="save"], .woocommerce-save-button')
		.first();

	await field.fill(key);
	await expect(async () => {
		await field.dispatchEvent('change');
		await expect(save).toBeEnabled({ timeout: 1_000 });
	}).toPass({ timeout: 15_000 });
	await save.click();
}

test.describe('integration settings', () => {
	test('exposes every documented field', async ({ page }) => {
		await page.goto(SETTINGS_URL);

		await expect(page.locator(FIELD.apiKey)).toBeVisible();
		await expect(page.locator(FIELD.position)).toBeVisible();
		await expect(page.locator(FIELD.buttonText)).toBeVisible();
		await expect(page.locator(FIELD.buttonStyle)).toBeVisible();
		await expect(page.locator(FIELD.consent)).toBeVisible();
		await expect(page.locator(FIELD.pageAddress)).toBeVisible();
	});

	/**
	 * Sending the address of a product page to ARkid is the one thing the plugin
	 * does with the address of the site, so it is off until it is asked for, and
	 * says what it sends where it is asked for.
	 */
	test('sends no page address until the box is checked, and remembers the choice', async ({
		page,
	}) => {
		const OPTION = 'woocommerce_arkid-catalogue-link_settings';
		const before = wp(['option', 'get', OPTION, '--format=json']);
		const save = page
			.locator('button[name="save"], .woocommerce-save-button')
			.first();

		try {
			await page.goto(SETTINGS_URL);
			const box = page.locator(FIELD.pageAddress);
			await expect(box).not.toBeChecked();
			await expect(
				page.getByText(
					'This is the only thing that sends the address of your site to ARkid.'
				)
			).toBeVisible();

			await expect(async () => {
				await box.check();
				await expect(save).toBeEnabled({ timeout: 1_000 });
			}).toPass({ timeout: 15_000 });
			await save.click();
			await expect(
				page.locator('.updated, .notice-success')
			).toBeVisible();

			expect(getSetting('fill_embedder_url')).toBe('yes');
			await expect(page.locator(FIELD.pageAddress)).toBeChecked();

			await expect(async () => {
				await page.locator(FIELD.pageAddress).uncheck();
				await expect(save).toBeEnabled({ timeout: 1_000 });
			}).toPass({ timeout: 15_000 });
			await save.click();
			await expect(
				page.locator('.updated, .notice-success')
			).toBeVisible();

			expect(getSetting('fill_embedder_url')).toBe('no');
		} finally {
			wp(['option', 'update', OPTION, before, '--format=json']);
		}
	});

	/**
	 * The key is a credential: it must not be sitting in the DOM as plain text
	 * on a screen a merchant might be sharing.
	 */
	test('masks the API key behind a reveal toggle', async ({ page }) => {
		await page.goto(SETTINGS_URL);

		const field = page.locator(FIELD.apiKey);
		await expect(field).toHaveAttribute('type', 'password');

		// The real toggle, not a `:near()` guess — a fuzzy selector here matched
		// the Save button and silently submitted the form mid-suite.
		const reveal = page.locator('button.arkid-catalogue-link__reveal');
		await expect(reveal).toHaveAttribute('aria-pressed', 'false');

		await reveal.click();
		await expect(field).toHaveAttribute('type', 'text');
		await expect(reveal).toHaveAttribute('aria-pressed', 'true');

		await reveal.click();
		await expect(field).toHaveAttribute('type', 'password');
	});

	test('persists a changed position and button text', async ({ page }) => {
		await page.goto(SETTINGS_URL);

		await page.selectOption(FIELD.position, 'above_product');
		await page.fill(FIELD.buttonText, 'View in 3D please');
		await page.click('button[name="save"], .woocommerce-save-button');

		await expect(page.locator('.updated, .notice-success')).toBeVisible();

		// Assert against the option, not the re-rendered form: the form could
		// echo back what was typed without WooCommerce having stored it.
		expect(getSetting('default_position')).toBe('above_product');
		expect(getSetting('button_text')).toBe('View in 3D please');
	});

	/**
	 * "None" shows nothing by itself, for a store that places its viewers with the
	 * block or the shortcode, and the button style is an outline until the theme's
	 * is chosen.
	 */
	test('persists the position None and the theme button style', async ({
		page,
	}) => {
		const OPTION = 'woocommerce_arkid-catalogue-link_settings';
		const before = wp(['option', 'get', OPTION, '--format=json']);

		try {
			await page.goto(SETTINGS_URL);

			await expect(page.locator(FIELD.buttonStyle)).toHaveValue(
				'outline'
			);
			await expect(
				page.locator(`${FIELD.position} option[value="none"]`)
			).toHaveText('None (use the block or shortcode)');

			await page.selectOption(FIELD.position, 'none');
			await page.selectOption(FIELD.buttonStyle, 'theme');
			await page.click('button[name="save"], .woocommerce-save-button');
			await expect(
				page.locator('.updated, .notice-success')
			).toBeVisible();

			expect(getSetting('default_position')).toBe('none');
			expect(getSetting('button_style')).toBe('theme');
			await expect(page.locator(FIELD.buttonStyle)).toHaveValue('theme');
		} finally {
			wp(['option', 'update', OPTION, before, '--format=json']);
		}
	});

	test('a saved position drives what the product page renders', async ({
		page,
	}) => {
		const fixtures = require('../.auth/fixtures.json');

		// Clear the per-product override so the site default is what applies.
		clearPosition(fixtures.withViewer);

		await page.goto(SETTINGS_URL);
		await page.selectOption(FIELD.position, 'button_only');
		await page.click('button[name="save"], .woocommerce-save-button');
		await expect(page.locator('.updated, .notice-success')).toBeVisible();

		await page.goto(wp(['post', 'url', String(fixtures.withViewer)]));
		await expect(
			page.locator('.arkid-catalogue-link__trigger--standalone')
		).toBeVisible();
	});

	/**
	 * An empty button text must fall back to the localized default rather than
	 * rendering an unlabelled control.
	 */
	test('an empty button text falls back to the default label', async ({
		page,
	}) => {
		const fixtures = require('../.auth/fixtures.json');

		await page.goto(SETTINGS_URL);
		await page.fill(FIELD.buttonText, '');
		await page.selectOption(FIELD.position, 'button_only');
		await page.click('button[name="save"], .woocommerce-save-button');
		await expect(page.locator('.updated, .notice-success')).toBeVisible();

		await page.goto(wp(['post', 'url', String(fixtures.withViewer)]));

		const label = await page
			.locator('.arkid-catalogue-link__trigger--standalone')
			.innerText();

		expect(label.trim()).not.toBe('');
	});

	test('says in what state the connection is and where a key comes from', async ({
		page,
	}) => {
		await page.goto(SETTINGS_URL);

		const status = page.locator('.arkid-catalogue-link__connection');
		await expect(status).toHaveAttribute('data-status', 'connected');
		await expect(status).toContainText('Connected');
		await expect(status).toContainText('in your ARkid account');
		await expect(
			page.getByRole('link', { name: /Get your API key/ }).first()
		).toHaveAttribute(
			'href',
			'https://catalogue.arkid.app/settings/developer'
		);
		await expect(
			page.getByRole('link', { name: 'support@arkid.app' })
		).toHaveAttribute('href', 'mailto:support@arkid.app');

		// The three steps: connected, and the product pages already show a viewer.
		await expect(
			page.getByRole('heading', { name: 'Set up ARkid' })
		).toBeVisible();
		await expect(
			page.getByText('Your ARkid account is connected.')
		).toBeVisible();
		await expect(page.getByText('products show a viewer.')).toBeVisible();
	});

	/**
	 * Where viewers appear is the second of the three steps, and it is done once
	 * the settings were saved with a position. A merchant is never asked for one
	 * apart from the key: WooCommerce saves every field of the form, so the first
	 * connect finishes the step. The settings that the suite seeds hold a key and
	 * no position, which is the state of a shop before its first save.
	 */
	test.describe('a position that was never saved', () => {
		const OPTION = 'woocommerce_arkid-catalogue-link_settings';
		let before = '';

		test.beforeEach(() => {
			before = wp(['option', 'get', OPTION, '--format=json']);
			wp([
				'eval',
				`$o = get_option( '${OPTION}', array() ); unset( $o['default_position'] ); update_option( '${OPTION}', $o );`,
			]);
		});

		test.afterEach(() => {
			wp(['option', 'update', OPTION, before, '--format=json']);
		});

		test('saving the key alone finishes the step of choosing it', async ({
			page,
		}) => {
			await page.goto(SETTINGS_URL);

			const step = page.locator('li.arkid-catalogue-link__step', {
				hasText: 'Choose where viewers appear',
			});
			const badge = step.locator('.arkid-catalogue-link__badge');
			await expect(badge).toHaveText('To do');
			expect(getSetting('default_position')).toBeUndefined();

			await saveKey(page, 'e2e-key');
			await expect(
				page.locator('.updated, .notice-success')
			).toBeVisible();

			await expect(badge).toHaveText('Done');
			// The form's own default, which applied until then.
			expect(getSetting('default_position')).toBe('below_product');
		});
	});

	test.describe('a key that is removed and put back', () => {
		test.afterEach(() => {
			// Whatever the test did, the other specs need the key they were seeded with.
			wp([
				'eval',
				"$o = get_option( 'woocommerce_arkid-catalogue-link_settings', array() ); $o['api_key'] = 'e2e-key'; update_option( 'woocommerce_arkid-catalogue-link_settings', $o );",
			]);
		});

		test('clearing the key says what it means, and a key that ARkid rejects is told too', async ({
			page,
		}) => {
			await page.goto(SETTINGS_URL);

			await saveKey(page, '');

			await expect(
				page.locator('#message', { hasText: 'the API key was removed' })
			).toBeVisible();
			await expect(
				page.locator('.arkid-catalogue-link__connection')
			).toHaveAttribute('data-status', 'missing');

			await saveKey(page, 'bad-key');

			await expect(
				page.locator('#message', {
					hasText: 'the API key was rejected',
				})
			).toBeVisible();
			await expect(
				page.locator('.arkid-catalogue-link__connection')
			).toHaveAttribute('data-status', 'rejected');
			await expect(page.getByText('API key rejected')).toBeVisible();

			await saveKey(page, 'e2e-key');

			await expect(
				page.locator('#message', { hasText: 'connected successfully' })
			).toBeVisible();
			await expect(
				page.locator('.arkid-catalogue-link__connection')
			).toHaveAttribute('data-status', 'connected');
		});
	});
});

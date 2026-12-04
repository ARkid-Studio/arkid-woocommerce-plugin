const { test, expect } = require('@playwright/test');
const { clearPosition, getApiKey, getSetting, wp } = require('../helpers');

const SETTINGS_URL =
	'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link';

// The key that global-setup puts in the connector's setting.
const E2E_KEY = 'e2e-key';

// WooCommerce derives field ids from `woocommerce_<integration id>_<field>`.
const FIELD = {
	key: '#woocommerce_arkid-catalogue-link_arkid_key',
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
 * that silently fails to persist is indistinguishable from a rendering bug.
 * The API key is not one of them: it is kept in Settings → Connectors, and this
 * screen only says where (see connectors.spec.js).
 *
 * Runs under the block-theme project only; playwright.config.js narrows the
 * classic project to the front-end specs, because the admin does not vary with
 * the storefront theme.
 */
test.describe('integration settings', () => {
	test('exposes every documented field', async ({ page }) => {
		await page.goto(SETTINGS_URL);

		await expect(page.locator(FIELD.key)).toBeVisible();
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
	 * The key is a credential: it must not be sitting in the DOM as plain text on
	 * a screen a merchant might be sharing, so the screen does not print it at
	 * all. It says where the key is kept and links to where it is changed.
	 */
	test('says where the API key is kept and never prints it', async ({
		page,
	}) => {
		await page.goto(SETTINGS_URL);

		const row = page.locator(FIELD.key);
		await expect(row).toHaveAttribute('data-source', 'connector');
		await expect(row).toHaveText(
			'The API key is set in Settings → Connectors.'
		);
		await expect(
			page.getByRole('link', { name: 'Open Connectors' })
		).toHaveAttribute('href', /\/wp-admin\/options-connectors\.php$/);
		await expect(
			page.getByText(
				'WordPress stores the key in your database as plain text'
			)
		).toBeVisible();

		await expect(page.locator('input[type="password"]')).toHaveCount(0);
		await expect(page.locator('input[name$="_api_key"]')).toHaveCount(0);
		expect(await page.content()).not.toContain(E2E_KEY);
	});

	test('the link goes to the connector, where the key is changed', async ({
		page,
	}) => {
		await page.goto(SETTINGS_URL);

		await page.getByRole('link', { name: 'Open Connectors' }).click();

		await expect(page).toHaveURL(/options-connectors\.php$/);
		await expect(page.getByText('ARkid', { exact: true })).toBeVisible();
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
	 * apart from the rest: WooCommerce saves every field of the form, so the first
	 * save finishes the step. The settings that the suite seeds hold no position,
	 * which is the state of a shop before its first save.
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

		test('saving the settings finishes the step of choosing it', async ({
			page,
		}) => {
			await page.goto(SETTINGS_URL);

			const step = page.locator('li.arkid-catalogue-link__step', {
				hasText: 'Choose where viewers appear',
			});
			const badge = step.locator('.arkid-catalogue-link__badge');
			await expect(badge).toHaveText('To do');
			expect(getSetting('default_position')).toBeUndefined();

			await page.fill(FIELD.buttonText, 'See it in 3D');
			await page.click('button[name="save"], .woocommerce-save-button');
			await expect(
				page.locator('.updated, .notice-success')
			).toBeVisible();

			await expect(badge).toHaveText('Done');
			// The form's own default, which applied until then.
			expect(getSetting('default_position')).toBe('below_product');
		});
	});

	test('saving the settings changes neither the key nor what is asked of ARkid', async ({
		page,
	}) => {
		await page.goto(SETTINGS_URL);

		await page.fill(FIELD.buttonText, 'Look in 3D');
		await page.click('button[name="save"], .woocommerce-save-button');
		await expect(page.locator('.updated, .notice-success')).toBeVisible();

		expect(getApiKey()).toBe(E2E_KEY);
		await expect(page.locator(FIELD.key)).toHaveAttribute(
			'data-source',
			'connector'
		);
		expect(getSetting('api_key')).toBeUndefined();
	});
});

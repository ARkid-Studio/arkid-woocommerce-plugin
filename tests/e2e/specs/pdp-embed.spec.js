const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const {
	activateTheme,
	permalink,
	setPosition,
	viewerSandbox,
} = require('../helpers');

const fixtures = JSON.parse(
	fs.readFileSync(path.join(__dirname, '../.auth/fixtures.json'), 'utf8')
);

/**
 * Product display page embeds — the plugin's primary surface.
 *
 * Every test here runs once per theme family, because the two render the product
 * page through completely different machinery and the plugin has to hook both:
 *
 *  - classic: WooCommerce's PHP template fires `woocommerce_after_single_product_summary`
 *    and friends, with the data tabs hooked at priority 10.
 *  - block:   the page is blocks, and WooCommerce's SingleProductTemplateCompatibility
 *    buffers those same actions and injects them around specific blocks.
 *
 * That difference is not cosmetic. "Below product" rendered *underneath the
 * reviews* on every block theme until the block path got its own hook, and no
 * spec caught it because the suite only ever ran against whatever theme happened
 * to be active. The theme comes from the Playwright project, see
 * playwright.config.js.
 */
test.describe('PDP embeds', () => {
	test.beforeAll(({}, testInfo) => {
		activateTheme(testInfo.project.metadata.theme);
	});

	test('renders an inline viewer above the product', async ({ page }) => {
		setPosition(fixtures.withViewer, 'above_product');
		await page.goto(permalink(fixtures.withViewer));

		const embed = page.locator('.arkid-catalogue-link__embed--above');
		await expect(embed).toBeVisible();
		await expect(embed.locator('iframe')).toHaveAttribute(
			'sandbox',
			viewerSandbox()
		);
	});

	/**
	 * The regression that motivated running this file twice.
	 */
	test('renders below the product but above the data tabs', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'below_product');
		await page.goto(permalink(fixtures.withViewer));

		const embed = page.locator('.arkid-catalogue-link__embed--below');
		await expect(embed.locator('iframe')).toBeVisible();

		const tabs = page.locator('.woocommerce-tabs');
		expect(
			await tabs.count(),
			'Without the tabs on the page this assertion proves nothing.'
		).toBeGreaterThan(0);

		const embedBox = await embed.boundingBox();
		const tabsBox = await tabs.boundingBox();
		expect(embedBox.y).toBeLessThan(tabsBox.y);
	});

	test('renders exactly one viewer, never a duplicate', async ({ page }) => {
		setPosition(fixtures.withViewer, 'below_product');
		await page.goto(permalink(fixtures.withViewer));

		// On a block theme BOTH the block filter and the legacy action fire for
		// the same product; only one of them may produce output.
		await expect(
			page.locator('.arkid-catalogue-link__embed--below')
		).toHaveCount(1);
	});

	test('renders a standalone button that opens the modal', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'button_only');
		await page.goto(permalink(fixtures.withViewer));

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		await expect(trigger).toBeVisible();
		await expect(trigger).toHaveAttribute('aria-expanded', 'false');

		await trigger.click();

		const dialog = page.locator('#arkid-catalogue-link__dialog');
		await expect(dialog).toBeVisible();
		await expect(dialog.locator('iframe')).toHaveCount(1);
		// The accessible name comes from the server's translatable strings.
		await expect(dialog.locator('iframe')).toHaveAttribute(
			'title',
			/ — 3D viewer$/
		);
		// Built by the script, from what the server printed on the dialog.
		await expect(dialog.locator('iframe')).toHaveAttribute(
			'sandbox',
			viewerSandbox()
		);
		await expect(trigger).toHaveAttribute('aria-expanded', 'true');
	});

	/**
	 * The modal trusts a trigger's `data-embed-url`, and WordPress lets a user
	 * without `unfiltered_html` keep `class` and `data-*` on a button — so a
	 * trigger can be planted in a product description. Before the script checked
	 * the URL against the allow-list, a `javascript:` value became an iframe
	 * `src` and ran in the page's own origin.
	 */
	test('refuses a planted trigger whose embed URL is not an ARkid host', async ({
		page,
	}) => {
		// The standalone button position puts the dialog and the script on the page.
		setPosition(fixtures.withViewer, 'button_only');
		await page.goto(permalink(fixtures.withViewer));

		await page.evaluate(() => {
			window.__pwned = false;
			const planted = document.createElement('button');
			planted.id = 'planted-trigger';
			planted.className = 'arkid-catalogue-link__trigger';
			planted.setAttribute(
				'data-embed-url',
				'javascript:parent.__pwned = true'
			);
			document.body.appendChild(planted);
		});

		// A dispatched click, not a pointer click: the planted element has no size
		// to aim at, and a script (or a visitor's own click on injected markup)
		// needs no visible target either.
		await page.locator('#planted-trigger').dispatchEvent('click');

		const dialog = page.locator('#arkid-catalogue-link__dialog');
		await expect(dialog).toBeHidden();
		await expect(dialog.locator('iframe')).toHaveCount(0);
		expect(await page.evaluate(() => window.__pwned)).toBe(false);
	});

	test('closes the modal on Escape and restores focus', async ({ page }) => {
		setPosition(fixtures.withViewer, 'button_only');
		await page.goto(permalink(fixtures.withViewer));

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		await trigger.click();
		await page.keyboard.press('Escape');

		await expect(
			page.locator('#arkid-catalogue-link__dialog')
		).toBeHidden();
		await expect(trigger).toHaveAttribute('aria-expanded', 'false');
		// WCAG 2.2 AA.
		await expect(trigger).toBeFocused();
	});

	test('opening and closing repeatedly leaves one iframe', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'button_only');
		await page.goto(permalink(fixtures.withViewer));

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		const dialog = page.locator('#arkid-catalogue-link__dialog');

		for (let i = 0; i < 3; i++) {
			await trigger.click();
			await expect(dialog).toBeVisible();
			await page.keyboard.press('Escape');
			await expect(dialog).toBeHidden();
		}

		await trigger.click();
		await expect(dialog.locator('iframe')).toHaveCount(1);
	});

	/**
	 * The browser-level guard for the classic gallery bug: a product with no
	 * featured image used to have every gallery slide replaced by a viewer.
	 */
	test('a product without a featured image gets exactly one viewer slide', async ({
		page,
	}) => {
		setPosition(fixtures.noFeatured, 'first_image');
		await page.goto(permalink(fixtures.noFeatured));

		await expect(
			page.locator('.arkid-catalogue-link__slide--first')
		).toHaveCount(1);
	});

	test('always emits a no-script fallback link', async ({ page }) => {
		setPosition(fixtures.withViewer, 'below_product');
		await page.goto(permalink(fixtures.withViewer));

		const noscript = page.locator(
			'.arkid-catalogue-link__embed--below noscript'
		);
		await expect(noscript).toHaveCount(1);
	});

	/**
	 * The viewer is a third-party iframe, so its URL is the one thing that must
	 * never be built wrong: an un-allow-listed host renders nothing at all, and a
	 * missing `source` costs ARkid their attribution.
	 */
	test('the iframe points at an allow-listed host and carries our source', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'above_product');
		await page.goto(permalink(fixtures.withViewer));

		const src = await page
			.locator('.arkid-catalogue-link__embed--above iframe')
			.getAttribute('src');

		const url = new URL(src);
		expect(url.protocol).toBe('https:');
		expect(url.hostname).toBe('catalogue.arkid.app');
		expect(url.searchParams.get('source')).toBe('woocommerce');
		expect(src.match(/source=/g)).toHaveLength(1);
	});
});

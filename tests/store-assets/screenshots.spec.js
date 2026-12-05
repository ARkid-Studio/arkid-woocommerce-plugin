const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { permalink, setPosition, wp } = require('../e2e/helpers');
const config = require('./config');

const { productId, listProductIds, hero } = JSON.parse(
	fs.readFileSync(path.join(config.STATE_DIR, 'fixtures.json'), 'utf8')
);

const SETTINGS_URL =
	'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link';
// Newest first, the order a merchant who just added viewers cares about.
const VIEWERS_URL =
	'/wp-admin/admin.php?page=arkid-viewers&orderby=row_number&order=desc';
// For the shots whose subject takes more than 800 pixels: the Overview, the
// whole Products list and a dialog with a form that scrolls.
const TALL_VIEWPORT = { width: 1280, height: 1250 };
const OVERVIEW_URL = '/wp-admin/admin.php?page=arkid-overview';
const PRODUCTS_URL = '/wp-admin/edit.php?post_type=product';

/**
 * Hides the admin furniture that is not about this plugin: update nags and the
 * admin bar's update count, WooCommerce promos, the "Screen Options" tabs and
 * the footer. A screenshot with "WordPress 7.1 is available!" across the top
 * dates itself in a week. The admin bar's avatar comes from Gravatar, which a
 * machine without a route to it never gets, and it shows as a broken picture.
 */
const CLEAN_ADMIN_CSS = `
	#wpbody-content .notice,
	#wpbody-content .updated,
	#wpbody-content .error,
	.woocommerce-message,
	#wp-admin-bar-updates,
	#wp-admin-bar-my-account .avatar,
	#screen-meta-links,
	#wpfooter,
	#adminmenu .update-plugins,
	#adminmenu .awaiting-mod,
	#adminmenu span[class*='badge'],
	#adminmenu span[class*='count'] { display: none !important; }
`;

// Anything smaller than this is a viewer that never drew its model: a blank
// canvas compresses to almost nothing. Fail loudly instead of publishing it.
const MIN_VIEWER_PNG_BYTES = 40_000;

function outFile(n) {
	return path.join(config.OUT_DIR, `screenshot-${n}.png`);
}

// Generous: grabbing a frame while a CI runner renders WebGL in software can
// take far longer than the default.
const CAPTURE_TIMEOUT = 60_000;

async function shoot(page, n, options = {}) {
	await page.screenshot({
		path: outFile(n),
		animations: 'disabled',
		timeout: CAPTURE_TIMEOUT,
		...options,
	});
}

/**
 * Wait until the pictures of ARkid and of the shop that are on screen have been
 * fetched.
 *
 * The covers come from cloud.arkid.app after the page has loaded, so a shot
 * taken at once shows empty squares where they go. Only what is on screen is
 * waited for, because a lazy picture below the fold is never fetched, and only
 * what the shot is about: the admin bar's avatar comes from Gravatar, which a
 * machine without a route to it never gets, and no caption speaks of it.
 */
async function picturesLoaded(page) {
	await page.waitForFunction(() =>
		[...document.images]
			.filter(
				(image) =>
					(image.src.startsWith(window.location.origin) ||
						image.src.startsWith('https://cloud.arkid.app/')) &&
					image.getClientRects().length > 0 &&
					image.getBoundingClientRect().top < window.innerHeight
			)
			.every((image) => image.complete && image.naturalWidth > 0)
	);
}

/**
 * Wait until the viewer iframe has actually drawn its 3D model.
 *
 * The iframe's `load` event fires long before that: the model is fetched and
 * decoded afterwards and drawn on a software GL stack, so a screenshot taken on
 * `load` is a white box.
 */
async function waitForViewer(page, iframe) {
	await iframe.scrollIntoViewIfNeeded();
	const frame = await (await iframe.elementHandle()).contentFrame();
	await frame.waitForLoadState('load');
	// `attached`, not `visible`: the viewer keeps an off-screen canvas ahead of
	// the one it draws on, and waiting for the first to be visible never ends.
	await frame.locator('canvas').first().waitFor({ state: 'attached' });
	await page.waitForTimeout(9_000);

	// A page screenshot clipped to the iframe, not `iframe.screenshot()`. An
	// element screenshot first waits for the element to sit still across
	// animation frames, and while a CI runner renders WebGL in software the page
	// rarely gets two quiet frames: it timed out there while passing locally.
	const box = await iframe.boundingBox();
	if (!box) {
		throw new Error('The viewer iframe has no layout box to check.');
	}
	const view = page.viewportSize();
	const x = Math.max(0, box.x);
	const y = Math.max(0, box.y);
	const probe = await page.screenshot({
		timeout: CAPTURE_TIMEOUT,
		clip: {
			x,
			y,
			width: Math.min(box.width, view.width - x),
			height: Math.min(box.height, view.height - y),
		},
	});
	expect(
		probe.length,
		'The viewer iframe looks empty — the 3D model did not render.'
	).toBeGreaterThan(MIN_VIEWER_PNG_BYTES);
}

test.describe.configure({ mode: 'serial' });

test.describe('admin', () => {
	// Unload the viewer of the dialog that has one before the next test starts: see
	// the storefront tests below.
	test.afterEach(async ({ page }) => {
		await page.goto('about:blank').catch(() => {});
	});

	test('screenshot 1: picking a viewer on the product edit screen', async ({
		page,
	}) => {
		await page.goto(`/wp-admin/post.php?post=${productId}&action=edit`);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });

		const box = page.locator('#arkid-catalogue-link-metabox');
		await expect(box).toBeVisible();

		// Open the real picker: it queries the plugin's REST route, which asks
		// the (stubbed) ARkid API for the catalogue.
		await box.locator('.select2-selection').click();
		const options = page.locator('.select2-results__option');
		await expect(options.first()).toBeVisible();
		await expect(options).toHaveCount(config.loadViewers().length);

		const heroOption = page.locator('.select2-results__option', {
			hasText: hero.product_name,
		});
		await heroOption.hover();
		await shoot(page, 1);

		// Finish the flow, so the storefront shots have a viewer to show — and
		// so the real save path (REST fetch, snapshot into post meta) is what
		// attaches it.
		await heroOption.click();
		await page.click('#publish');
		await page.waitForURL(/message=1/);
		expect(
			wp(['post', 'meta', 'get', String(productId), '_arkid_embed_id'])
		).toBe(hero.embed_id);
	});

	test('screenshot 4: integration settings', async ({ page }) => {
		await page.setViewportSize(TALL_VIEWPORT);
		await page.goto(SETTINGS_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		await expect(
			page.locator('#woocommerce_arkid-catalogue-link_arkid_key')
		).toBeVisible();
		// As tall as the form, to its Save button: the caption names the default
		// position, the button text and the consent setting, which are below the
		// key and are cut off by a screen's height.
		const save = await page
			.locator('#mainform .woocommerce-save-button')
			.boundingBox();
		await page.setViewportSize({
			width: TALL_VIEWPORT.width,
			height: Math.ceil(save.y + save.height + 24),
		});
		await shoot(page, 4);
	});

	test('screenshot 5: the ARkid Viewers list', async ({ page }) => {
		await page.goto(VIEWERS_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		// One page of the list holds 20 viewers unless the user chose otherwise.
		await expect(page.locator('.wp-list-table tbody tr')).toHaveCount(
			Math.min(config.loadViewers().length, 20)
		);
		// A handful of rows does not fill a screen; crop to the table instead of
		// publishing a picture that is mostly empty grey. Tall enough for every
		// row, or the newest viewer — the one that leads — would be cut off.
		await shoot(page, 5, {
			clip: { x: 0, y: 0, width: 1280, height: 700 },
		});
	});

	test('screenshot 6: the ARkid Overview', async ({ page }) => {
		await page.setViewportSize(TALL_VIEWPORT);
		await page.goto(OVERVIEW_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		await expect(
			page.getByRole('heading', { name: 'ARkid Overview', level: 1 })
		).toBeVisible();
		await expect(
			page.locator('.arkid-catalogue-link__kpi').first()
		).toBeVisible();
		await expect(
			page
				.locator('.arkid-catalogue-link__card', {
					hasText: 'Top viewers',
				})
				.first()
		).toBeVisible();
		// As tall as the page, or the foot of the cards (the five busiest viewers)
		// is cut off. The pictures of the rows that come into view load after
		// the page has grown, so they are waited for below.
		const overview = await page
			.locator('.arkid-catalogue-link__overview')
			.boundingBox();
		await page.setViewportSize({
			width: TALL_VIEWPORT.width,
			height: Math.ceil(overview.y + overview.height + 24),
		});
		await picturesLoaded(page);
		await shoot(page, 6);
	});

	test('screenshot 7: the ARkid column of the Products list', async ({
		page,
	}) => {
		await page.setViewportSize(TALL_VIEWPORT);
		await page.goto(PRODUCTS_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		// The hero, which shot 1 linked, and the rows the config adds.
		await expect(page.locator('#the-list tr')).toHaveCount(
			1 + listProductIds.length
		);
		await expect(page.locator('thead th#arkid')).toHaveText('ARkid');
		await expect(
			page
				.locator('#the-list tr')
				.filter({ hasText: hero.product_name })
				.first()
				.locator('.column-arkid')
		).toContainText('Linked');
		await picturesLoaded(page);
		// To the foot of the list: below it the page is only grey.
		await shoot(page, 7, {
			clip: { x: 0, y: 0, width: 1280, height: 1000 },
		});
	});

	test('screenshot 8: editing the look of a viewer', async ({ page }) => {
		test.setTimeout(300_000);
		await page.goto(VIEWERS_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		// The hero's viewer: it draws its own brand's logo in the 3D scene, and
		// only an approved brand's may appear (see config.js).
		await page
			.locator('#the-list tr')
			.filter({ hasText: hero.product_name })
			.getByRole('button', { name: /^Edit look of / })
			.click();

		const dialog = page.getByRole('dialog', { name: /^Edit look/ });
		await expect(dialog).toBeVisible();
		await waitForViewer(page, dialog.locator('iframe'));
		await shoot(page, 8);
	});

	test('screenshot 9: creating a viewer from the catalogue', async ({
		page,
	}) => {
		await page.setViewportSize(TALL_VIEWPORT);
		await page.goto(VIEWERS_URL);
		await page.addStyleTag({ content: CLEAN_ADMIN_CSS });
		await page.getByRole('button', { name: 'Add viewer' }).click();

		const dialog = page.getByRole('dialog', { name: /^Create a viewer/ });
		await expect(dialog).toBeVisible();
		// The hero's model, for the same reason as in shot 8: the picture is its
		// cover, and the brand is one whose name may be shown.
		await dialog.locator('input[type="radio"][value="pdp"]').check();
		await dialog
			.getByLabel('Brand', { exact: true })
			.selectOption(hero.brand_name);
		await dialog
			.getByLabel('Model', { exact: true })
			.selectOption(hero.product_id);
		// The model's colours and look are fetched once it is chosen; the shot is
		// of the form they fill, not of the spinner that stands in for it.
		await expect(dialog.getByText('Loading the model')).toBeHidden();
		await expect(
			dialog.getByRole('checkbox', { name: hero.colors[0].name })
		).toBeVisible();
		await expect(
			dialog.locator('.arkid-catalogue-link__create-image')
		).toBeVisible();
		await picturesLoaded(page);
		// To just under the dialog, which is as tall as its form.
		await shoot(page, 9, {
			clip: { x: 0, y: 0, width: 1280, height: 1100 },
		});
	});
});

test.describe('storefront', () => {
	// The merchant's view of the shop has an admin bar; a shopper's does not.
	test.use({
		storageState: { cookies: [], origins: [] },
		viewport: { width: 1280, height: 1000 },
	});

	// A CI runner renders the 3D model in software: one storefront shot took
	// 84-108 s there (26 s locally), against the config's 120 s per test.
	test.describe.configure({ timeout: 300_000 });

	// Unload the viewer before Playwright tears the context down. Its render
	// loop keeps the software GPU busy until the page goes away, and on CI the
	// next test could not even open its browser context: "Test timeout ...
	// exceeded while setting up 'context'".
	test.afterEach(async ({ page }) => {
		await page.goto('about:blank').catch(() => {});
	});

	test('screenshot 2: the viewer below the product', async ({ page }) => {
		setPosition(productId, 'below_product');
		await page.goto(permalink(productId));

		const embed = page.locator('.arkid-catalogue-link__embed--below');
		await expect(embed).toBeVisible();
		await waitForViewer(page, embed.locator('iframe'));

		// From the top of the page down to just under the viewer: the product
		// above it is the context that shows WHERE the viewer sits. The rest of
		// the page (description, footer) is only height.
		await page.evaluate(() => window.scrollTo(0, 0));
		const box = await embed.boundingBox();
		await shoot(page, 2, {
			fullPage: true,
			clip: {
				x: 0,
				y: 0,
				width: 1280,
				height: Math.ceil(box.y + box.height + 24),
			},
		});
	});

	test('screenshot 3: the viewer in a modal from the gallery', async ({
		page,
	}) => {
		setPosition(productId, 'last_image');
		await page.goto(permalink(productId));

		// The viewer is the last slide of the product gallery; opening it is what
		// the shopper does, so do exactly that.
		await page.locator('.arkid-catalogue-link__trigger').first().click();
		const dialog = page.locator('#arkid-catalogue-link__dialog');
		await expect(dialog).toBeVisible();
		await waitForViewer(page, dialog.locator('iframe'));
		await shoot(page, 3);
	});
});

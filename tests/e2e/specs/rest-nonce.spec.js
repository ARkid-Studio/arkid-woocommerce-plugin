const { test, expect } = require('@playwright/test');
const { wp } = require('../helpers');

const VIEWERS = '/wp-admin/admin.php?page=arkid-viewers';
const HOUR = 3600 * 1000;

/** What WordPress does not accept as a nonce, however it came to be that way. */
const STALE = '0123456789';

/**
 * What reached the stubbed API as a PUT, oldest first.
 *
 * @return {Array<Object>} The bodies, each with the `embed_id` they were for.
 */
function puts() {
	return JSON.parse(
		wp([
			'eval',
			`echo wp_json_encode( get_option( 'arkid_e2e_puts', array() ) );`,
		])
	);
}

function resetStub() {
	wp([
		'eval',
		`foreach ( array( 'arkid_e2e_look', 'arkid_e2e_put', 'arkid_e2e_looks', 'arkid_e2e_puts', 'arkid_e2e_viewers' ) as $name ) { delete_option( $name ); }`,
	]);
}

/**
 * Note every answer of the plugin's route for a viewer and of the nonce endpoint,
 * in the order they come.
 *
 * @param {import('@playwright/test').Page} page
 * @return {Array<{what: string, status: number, nonce?: string, code?: string}>} Filled as the page goes.
 */
function watchRequests(page) {
	const seen = [];
	page.on('response', async (response) => {
		const url = decodeURIComponent(response.url());
		if (url.includes('admin-ajax.php?action=rest-nonce')) {
			seen.push({ what: 'renewal', status: response.status() });
		} else if (
			url.includes('arkid-catalogue-link/v1/embeds/e2e-viewer') &&
			response.request().method() === 'POST'
		) {
			const body = await response.json().catch(() => ({}));
			seen.push({
				what: 'save',
				status: response.status(),
				nonce: response.request().headers()['x-wp-nonce'],
				code: body.code,
			});
		}
	});
	return seen;
}

function moonGraphite(page, pressed) {
	return page
		.locator('#the-list tr')
		.first()
		.locator('.column-colors')
		.getByRole('button', { name: 'Moon Graphite', pressed });
}

function nonceOfPage(page) {
	return page.evaluate(() => window.arkidCatalogueLinkAdmin.nonce);
}

/**
 * The REST nonce of the admin scripts: one that WordPress no longer accepts is
 * renewed from `admin-ajax.php?action=rest-nonce`, and one that is about to stop
 * being accepted is renewed before a save can meet it.
 *
 * WordPress cannot be made to age its nonces here, and it does not need to be: a
 * nonce that has expired is, to WordPress, one that it does not accept
 * (`rest_cookie_invalid_nonce`), which `STALE` is. The browser's clock is moved
 * instead, with Playwright's, to make the script think the page is old. The
 * endpoint that answers is WordPress's own.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('The REST nonce of a page that was left open', () => {
	test.beforeEach(async ({ page }) => {
		resetStub();
		// A browser must never reach ARkid from a test.
		await page.route('https://catalogue.arkid.app/**', (route) =>
			route.fulfill({
				contentType: 'text/html',
				body: '<!doctype html><title>stub</title><p>Stub viewer</p>',
			})
		);
		await page.route('https://cloud.arkid.app/**', (route) =>
			route.fulfill({
				contentType: 'image/png',
				body: Buffer.from(
					'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
					'base64'
				),
			})
		);
	});

	test.afterEach(() => {
		resetStub();
	});

	test('the script is told how long a nonce is sure to last', async ({
		page,
	}) => {
		await page.goto(VIEWERS);

		const settings = await page.evaluate(() => ({
			nonce: window.arkidCatalogueLinkAdmin.nonce,
			nonceUrl: window.arkidCatalogueLinkAdmin.nonceUrl,
			nonceTtl: window.arkidCatalogueLinkAdmin.nonceTtl,
		}));

		expect(settings.nonce).toMatch(/^[0-9a-f]{10}$/);
		expect(settings.nonceUrl).toContain('admin-ajax.php?action=rest-nonce');
		// Half of the day that WordPress counts a nonce valid for. `wp_localize_script`
		// prints every scalar as text.
		expect(Number(settings.nonceTtl)).toBe(12 * 3600);
	});

	test('a nonce that WordPress refuses is renewed and the click is still saved', async ({
		page,
	}) => {
		const seen = watchRequests(page);
		await page.goto(VIEWERS);
		await page.evaluate((stale) => {
			window.arkidCatalogueLinkAdmin.nonce = stale;
		}, STALE);

		await moonGraphite(page, false).click();
		await expect.poll(() => puts().length).toBe(1);

		const fresh = await nonceOfPage(page);
		expect(fresh).toMatch(/^[0-9a-f]{10}$/);
		expect(fresh).not.toBe(STALE);
		// The answers are noted as they are read, a moment after the stub has the PUT.
		await expect
			.poll(() => seen)
			.toEqual([
				{
					what: 'save',
					status: 403,
					nonce: STALE,
					code: 'rest_cookie_invalid_nonce',
				},
				{ what: 'renewal', status: 200 },
				{ what: 'save', status: 200, nonce: fresh, code: undefined },
			]);
		expect(puts()[0].embed_id).toBe('e2e-viewer');

		// Said nowhere as a failure, and kept: it is what a reload shows.
		await expect(
			page.locator('.arkid-catalogue-link__list-notice.notice-error')
		).toHaveCount(0);
		await page.reload();
		await expect(moonGraphite(page, true)).toBeVisible();
	});

	test('a nonce that is about to expire is renewed on the first click, before a save uses it', async ({
		page,
	}) => {
		await page.clock.install();
		const seen = watchRequests(page);
		await page.goto(VIEWERS);

		// Eleven hours: more than nine tenths of the twelve that are sure.
		await page.clock.setSystemTime(Date.now() + 11 * HOUR);
		await moonGraphite(page, false).click();
		await expect.poll(() => puts().length).toBe(1);

		const fresh = await nonceOfPage(page);
		await expect
			.poll(() => seen)
			.toEqual([
				{ what: 'renewal', status: 200 },
				{ what: 'save', status: 200, nonce: fresh, code: undefined },
			]);
	});

	test('a young nonce is not renewed', async ({ page }) => {
		await page.clock.install();
		const seen = watchRequests(page);
		await page.goto(VIEWERS);

		await page.clock.setSystemTime(Date.now() + 10 * HOUR);
		await moonGraphite(page, false).click();
		await expect.poll(() => puts().length).toBe(1);

		await expect
			.poll(() => seen.map((call) => call.what))
			.toEqual(['save']);
		// And nothing comes after it.
		await page.waitForTimeout(500);
		expect(seen).toHaveLength(1);
	});

	test('a click that is saved as the page is left does not meet an expired nonce', async ({
		page,
	}) => {
		await page.clock.install();
		await page.goto(VIEWERS);
		// A tab that has been open for a day: the nonce is gone, and the script knows
		// how old the page is. Time stops there, so that the pause before the save
		// never ends and the page is left with the click still waiting.
		await page.evaluate((stale) => {
			window.arkidCatalogueLinkAdmin.nonce = stale;
		}, STALE);
		await page.clock.pauseAt(Date.now() + 11 * HOUR);

		const renewed = page.waitForResponse((response) =>
			response.url().includes('action=rest-nonce')
		);
		await moonGraphite(page, false).click();
		await renewed;
		expect(puts()).toHaveLength(0);

		// The save that is sent now is the one of the page being left. It has no time
		// to renew a nonce after a refusal: the renewal above has to be the one.
		await page.goto('/wp-admin/index.php');

		await expect.poll(() => puts().length).toBe(1);
		expect(puts()[0].embed_id).toBe('e2e-viewer');
	});
});

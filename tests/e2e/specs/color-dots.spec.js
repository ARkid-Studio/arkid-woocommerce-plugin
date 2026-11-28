const { test, expect } = require('@playwright/test');
const { wp } = require('../helpers');

const fixtures = require('../.auth/fixtures.json');

const VIEWERS = '/wp-admin/admin.php?page=arkid-viewers';
const PRODUCTS = '/wp-admin/edit.php?post_type=product';

const COPPER = '887054d4-4d59-11f1-45ee-903d874f4ba7';
const GRAPHITE = '8dae23b3-4d59-11f1-88ee-7e3b4ee7b7d2';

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
 * The colour dots of a viewer, which are buttons for the admin.
 *
 * @param {import('@playwright/test').Locator} scope
 * @param {string}                             name
 * @param {boolean}                            pressed
 */
function dot(scope, name, pressed) {
	return scope.getByRole('button', { name, pressed });
}

/**
 * Clickable colour dots: the Viewers list, the Products list and the product
 * edit screen.
 *
 * The API stub (tests/e2e/mu-plugins/arkid-e2e-api-stub.php) keeps what a PUT sets
 * and lists the PUTs it got in `arkid_e2e_puts`. `e2e-viewer` shows "Copper Terra"
 * and hides "Moon Graphite"; both fixture products show it.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('Colour dots', () => {
	test.beforeEach(async ({ page }) => {
		resetStub();
		// A browser must never reach ARkid from a test: not the viewer, not the images.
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

	test('a click shows the colour at once and saves it after a pause', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Moon Graphite', false).click();

		// Shown at once; nothing has been sent yet.
		await expect(dot(colors, 'Moon Graphite', true)).toBeVisible();
		expect(puts()).toHaveLength(0);

		// The pause is 800 ms; the save is one request, posted and put at ARkid.
		await expect.poll(() => puts().length).toBe(1);
		expect(puts()[0]).toEqual({
			embed_id: 'e2e-viewer',
			variants: [COPPER, GRAPHITE],
		});

		// ARkid keeps it: it is what the page says after a reload.
		await page.reload();
		await expect(
			dot(
				page.locator('#the-list tr').first().locator('.column-colors'),
				'Moon Graphite',
				true
			)
		).toBeVisible();
	});

	test('a row of clicks is one request, with the colours as they were left', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Moon Graphite', false).click();
		await dot(colors, 'Copper Terra', true).click();
		await dot(colors, 'Copper Terra', false).click();
		await dot(colors, 'Moon Graphite', true).click();
		await dot(colors, 'Moon Graphite', false).click();

		await expect.poll(() => puts().length).toBe(1);
		// Wait for any request that a slow save might still send.
		await page.waitForTimeout(1200);
		expect(puts()).toEqual([
			{ embed_id: 'e2e-viewer', variants: [COPPER, GRAPHITE] },
		]);
		await expect(dot(colors, 'Copper Terra', true)).toBeVisible();
		await expect(dot(colors, 'Moon Graphite', true)).toBeVisible();
	});

	test('the last colour cannot be hidden', async ({ page }) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Copper Terra', true).click();

		await expect(dot(colors, 'Copper Terra', true)).toBeVisible();
		await expect(
			page.locator('.arkid-catalogue-link__list-notice.notice-error')
		).toContainText('A viewer has to show at least one colour.');
		await page.waitForTimeout(1200);
		expect(puts()).toHaveLength(0);
	});

	test('a save that ARkid refuses is taken back, with a notice', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_put', '503']);
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Moon Graphite', false).click();
		await expect(dot(colors, 'Moon Graphite', true)).toBeVisible();

		await expect(dot(colors, 'Moon Graphite', false)).toBeVisible();
		const notice = page.locator(
			'.arkid-catalogue-link__list-notice.notice-error'
		);
		await expect(notice).toContainText(
			'The colours could not be saved, so they are back as they were.'
		);
		await expect(notice).toContainText('ARkid could not be reached');
		expect(puts()).toHaveLength(1);
	});

	test('what ARkid says about the data is shown as it is said', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_put', '422']);
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Moon Graphite', false).click();

		await expect(
			page.locator('.arkid-catalogue-link__list-notice.notice-error')
		).toContainText('The colours could not be saved');
		await expect(dot(colors, 'Moon Graphite', false)).toBeVisible();
	});

	test('the keyboard toggles a colour', async ({ page }) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');
		const graphite = dot(colors, 'Moon Graphite', false);

		await graphite.focus();
		await page.keyboard.press('Space');

		await expect(dot(colors, 'Moon Graphite', true)).toBeFocused();
		await expect.poll(() => puts().length).toBe(1);
	});

	test('a click that is still waiting is sent when the page is left', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await dot(colors, 'Moon Graphite', false).click();
		// Gone before the 800 ms are over.
		await page.goto('/wp-admin/index.php');

		await expect.poll(() => puts().length).toBe(1);
		expect(puts()[0].variants).toEqual([COPPER, GRAPHITE]);
	});

	test('the Products list shows the same viewer in every row, and they change together', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);
		const chair = page
			.locator('#the-list tr')
			.filter({
				has: page.getByRole('link', { name: 'E2E Chair', exact: true }),
			})
			.locator('.column-arkid');
		const stool = page
			.locator('#the-list tr')
			.filter({
				has: page.getByRole('link', {
					name: 'E2E Stool (no featured image)',
					exact: true,
				}),
			})
			.locator('.column-arkid');

		await dot(chair, 'Moon Graphite', false).click();

		await expect(dot(chair, 'Moon Graphite', true)).toBeVisible();
		await expect(dot(stool, 'Moon Graphite', true)).toBeVisible();
		await expect.poll(() => puts().length).toBe(1);
		await expect(
			chair.locator('.arkid-catalogue-link__dots')
		).not.toHaveAttribute('aria-busy', 'true');
	});

	test('the product edit screen saves a click too, and says what it does', async ({
		page,
	}) => {
		await page.goto(
			`/wp-admin/post.php?post=${fixtures.withViewer}&action=edit`
		);
		const colors = page.locator('.arkid-catalogue-link__embed-colors');

		await expect(
			page.locator('.arkid-catalogue-link__embed-colors-hint')
		).toContainText('for every product that shows this viewer');
		await dot(colors, 'Moon Graphite', false).click();

		await expect.poll(() => puts().length).toBe(1);
		await expect(dot(colors, 'Moon Graphite', true)).toBeVisible();
	});

	test('dots are only pictures when the API key may not change the viewer', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_look', '{"can_edit":false}']);
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');

		await expect(
			colors.getByRole('img', { name: 'Copper Terra: shown' })
		).toBeVisible();
		await expect(
			colors.getByRole('img', { name: 'Moon Graphite: hidden' })
		).toBeVisible();
		await expect(colors.getByRole('button')).toHaveCount(0);
	});

	test('dots are only pictures for someone the site does not let write', async ({
		page,
	}) => {
		const mu = 'wp-content/mu-plugins/arkid-e2e-no-write.php';
		wp([
			'eval',
			`file_put_contents( ABSPATH . '${mu}', '<?php add_filter( "arkid_catalogue_link_write_capability", static fn() => "do_not_allow" );' );`,
		]);
		try {
			await page.goto(VIEWERS);
			const colors = page
				.locator('#the-list tr')
				.first()
				.locator('.column-colors');

			await expect(
				colors.getByRole('img', { name: 'Copper Terra: shown' })
			).toBeVisible();
			await expect(colors.getByRole('button')).toHaveCount(0);
		} finally {
			wp(['eval', `unlink( ABSPATH . '${mu}' );`]);
		}
	});
});

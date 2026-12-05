const { test, expect } = require('@playwright/test');
const { getApiKey, setApiKey, wp } = require('../helpers');

const OVERVIEW = '/wp-admin/admin.php?page=arkid-overview';
const SETTINGS_URL =
	'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link';

/**
 * WooCommerce → ARkid Overview.
 *
 * The API stub (tests/e2e/mu-plugins/arkid-e2e-api-stub.php) lists `e2e-viewer`,
 * which the two fixture products show. With `arkid_e2e_stats` set to `overview`
 * it answers GET /stats for the period that was asked, with two brands without a
 * viewer and two products of the catalogue; `down` makes the statistics fail.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('ARkid Overview', () => {
	test.beforeEach(async ({ page }) => {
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
		wp(['option', 'update', 'arkid_e2e_stats', 'overview']);
	});

	test.afterEach(() => {
		wp(['eval', "delete_option( 'arkid_e2e_stats' );"]);
	});

	test('shows the figures of the period, the busiest viewer, the brands and the products', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		await expect(
			page.getByRole('heading', { name: 'ARkid Overview', level: 1 })
		).toBeVisible();
		await expect(
			page.getByText('Connected', { exact: true })
		).toBeVisible();
		await expect(
			page.getByText('2 products show a 3D viewer')
		).toBeVisible();

		// 30 days of 10 impressions, against 30 days of 5: up 100%.
		const impressions = page
			.locator('.arkid-catalogue-link__kpi')
			.filter({ hasText: 'Impressions' });
		await expect(impressions).toContainText('300');
		await expect(impressions).toContainText('100%');
		await expect(impressions).toContainText('vs the previous 30 days');
		// Nothing before the interactions: no percentage, and it says so.
		await expect(
			page
				.locator('.arkid-catalogue-link__kpi')
				.filter({ hasText: 'Interactions' })
		).toContainText('No data for the period before');
		await expect(page.getByText('1 min 12 s')).toBeVisible();

		const top = page.locator('.arkid-catalogue-link__card', {
			hasText: 'Top viewers',
		});
		await expect(
			top.getByRole('button', { name: 'Preview E2E Viewer' })
		).toBeVisible();
		await expect(
			top.getByRole('link', { name: 'Shown on 2 products' })
		).toHaveAttribute('href', /arkid_embed=e2e-viewer/);

		const brands = page.locator('.arkid-catalogue-link__card', {
			hasText: 'Brands without a viewer',
		});
		await expect(brands).toContainText('Acme & Sons');
		await expect(brands).toContainText('4 models');
		await expect(brands).toContainText('Zeta');

		const latest = page.locator('.arkid-catalogue-link__card', {
			hasText: 'Latest products in the catalogue',
		});
		await expect(latest).toContainText('Viewer created');
		await expect(latest.getByRole('link')).toHaveCount(0);
	});

	test('the trend shows one series at a time, with its numbers as a table', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		const group = page.getByRole('group', { name: 'Series to show' });
		await expect(group).toBeVisible();
		const impressions = group.getByRole('button', { name: 'Impressions' });
		const interactions = group.getByRole('button', {
			name: 'Interactions',
		});
		await expect(impressions).toHaveAttribute('aria-pressed', 'true');

		const panel = (series) =>
			page.locator(
				`.arkid-catalogue-link__trend-panel[data-series="${series}"]`
			);
		await expect(panel('impressions')).toBeVisible();
		await expect(panel('interactions')).toBeHidden();

		await interactions.click();

		await expect(interactions).toHaveAttribute('aria-pressed', 'true');
		await expect(impressions).toHaveAttribute('aria-pressed', 'false');
		await expect(panel('interactions')).toBeVisible();
		await expect(panel('impressions')).toBeHidden();

		// The drawing has a text alternative, and so does the data.
		await expect(
			panel('interactions').getByRole('img', {
				name: 'Interactions: 60. Last 30 days.',
			})
		).toBeVisible();
		await panel('interactions')
			.getByText('Show the numbers as a table')
			.click();
		await expect(
			panel('interactions').getByRole('table').getByRole('row')
		).toHaveCount(31);
	});

	test('another period is chosen in the form and asked for', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		// Choosing sends nothing: the page is asked for with the button.
		await page.getByLabel('Period').selectOption('7');
		await expect(page).toHaveURL(/page=arkid-overview$/);
		await page.getByRole('button', { name: 'Apply' }).click();

		await expect(page).toHaveURL(/page=arkid-overview&days=7/);
		await expect(page.getByLabel('Period')).toHaveValue('7');
		await expect(
			page
				.locator('.arkid-catalogue-link__kpi')
				.filter({ hasText: 'Impressions' })
		).toContainText('70');
		await expect(
			page.getByText('vs the previous 7 days').first()
		).toBeVisible();
	});

	test('a top viewer can be previewed without leaving the page', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		await page
			.locator('.arkid-catalogue-link__ranking')
			.getByRole('button', { name: /^Preview / })
			.click();

		const dialog = page.getByRole('dialog');
		await expect(dialog).toBeVisible();
		await expect(dialog).toContainText('E2E Viewer');

		await page.keyboard.press('Escape');
		await expect(dialog).toBeHidden();
		await expect(page).toHaveURL(/page=arkid-overview/);
	});

	test('a brand without a viewer leads to a search for its products', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		const link = page.getByRole('link', {
			name: 'Find products of Acme & Sons',
		});
		// What the plugin writes: the ampersand is encoded, so it does not end
		// the search.
		await expect(link).toHaveAttribute(
			'href',
			/\/wp-admin\/edit\.php\?post_type=product&s=Acme%20%26%20Sons$/
		);
		await link.click();

		// Read the search the way the screen does, not the spelling of the
		// address: WordPress rewrites the address of every admin screen as the
		// page loads (`wp_admin_canonical_url()`), and writes a space as "+".
		await expect(page).toHaveURL(
			(url) =>
				url.pathname.endsWith('/wp-admin/edit.php') &&
				url.searchParams.get('post_type') === 'product' &&
				url.searchParams.get('s') === 'Acme & Sons'
		);
		await expect(page.locator('#post-search-input')).toHaveValue(
			'Acme & Sons'
		);
	});

	test('the coverage and what needs attention link to the lists that show them', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);

		const coverage = page.locator('.arkid-catalogue-link__card', {
			hasText: 'Coverage',
		});
		await expect(coverage).toContainText(
			'2 of 2 products with a 3D model show a viewer.'
		);
		await expect(coverage.getByRole('meter')).toHaveAttribute('value', '2');

		// The only viewer of the account has traffic, and both products show it.
		await expect(
			page.getByText('Nothing needs your attention.')
		).toBeVisible();
	});

	test('the statistics failing leave the rest of the page', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_stats', 'down']);

		await page.goto(OVERVIEW);

		await expect(
			page.getByText('ARkid could not give your statistics right now')
		).toBeVisible();
		await expect(
			page.getByText('2 products show a 3D viewer')
		).toBeVisible();
		await expect(page.getByText('Coverage', { exact: true })).toBeVisible();
		await expect(page.locator('.arkid-catalogue-link__kpi')).toHaveCount(0);
		// The viewers without interactions could not be counted: no reassurance.
		await expect(
			page.getByText('Nothing needs your attention.')
		).toHaveCount(0);
	});

	test.describe('with an API key that ARkid rejects', () => {
		let original;

		test.beforeEach(() => {
			original = getApiKey();
			setApiKey('bad-key');
		});

		test.afterEach(() => {
			setApiKey(original);
		});

		test('says so once, with the ways out', async ({ page }) => {
			await page.goto(OVERVIEW);

			const notice = page.locator('.arkid-catalogue-link__api-status');
			await expect(notice).toHaveCount(1);
			await expect(notice).toContainText('Check your API key');
			await expect(
				notice.getByRole('link', { name: 'Open Connectors' })
			).toHaveAttribute('href', /\/wp-admin\/options-connectors\.php$/);
			await expect(
				notice.getByRole('link', { name: /Get your API key/ })
			).toHaveAttribute(
				'href',
				'https://catalogue.arkid.app/settings/developer'
			);
			await expect(
				notice.getByRole('link', { name: 'Contact ARkid support' })
			).toHaveAttribute('href', 'mailto:support@arkid.app');
			await expect(page.getByText('API key rejected')).toBeVisible();

			await notice.getByRole('link', { name: 'Open Connectors' }).click();
			await expect(page).toHaveURL(/options-connectors\.php$/);
			await expect(
				page.getByText('ARkid', { exact: true })
			).toBeVisible();

			await page.goto(SETTINGS_URL);
			await expect(
				page.locator('.arkid-catalogue-link__connection')
			).toHaveAttribute('data-status', 'rejected');
		});
	});

	test('the two pages are tabs of each other and the viewers list keeps its address', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);
		const tabs = page.getByRole('navigation', { name: 'ARkid screens' });
		await expect(
			tabs.getByRole('link', { name: 'Overview' })
		).toHaveAttribute('aria-current', 'page');

		await tabs.getByRole('link', { name: 'Viewers' }).click();

		await expect(page).toHaveURL(/admin\.php\?page=arkid-viewers$/);
		await expect(
			page.getByRole('heading', { name: 'ARkid Viewers', level: 1 })
		).toBeVisible();
		await expect(
			page
				.getByRole('navigation', { name: 'ARkid screens' })
				.getByRole('link', { name: 'Viewers' })
		).toHaveAttribute('aria-current', 'page');
	});

	test('the plugin row links to the overview and to the viewers list', async ({
		page,
	}) => {
		await page.goto('/wp-admin/plugins.php');

		const row = page.locator('tr[data-slug="arkid-catalogue-link"]');
		await expect(
			row.getByRole('link', { name: 'Overview' })
		).toHaveAttribute('href', /admin\.php\?page=arkid-overview/);
		await expect(
			row.getByRole('link', { name: 'Viewers' })
		).toHaveAttribute('href', /admin\.php\?page=arkid-viewers$/);
	});
});

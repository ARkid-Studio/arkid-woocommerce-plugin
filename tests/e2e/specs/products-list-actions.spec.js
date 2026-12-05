const { test, expect } = require('@playwright/test');
const { wp } = require('../helpers');

const PRODUCTS = '/wp-admin/edit.php?post_type=product';
const DIALOG = '#arkid-catalogue-link-link-dialog';
const NOTICE = '.arkid-catalogue-link__list-notice';

/**
 * The row of a product, found by its own title.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          title
 */
function rowOf(page, title) {
	return page.locator('#the-list tr').filter({
		has: page.getByRole('link', { name: title, exact: true }),
	});
}

/**
 * A row's actions show on hover (WordPress keeps them off screen until then).
 *
 * @param {import('@playwright/test').Locator} row
 */
async function hover(row) {
	await row.hover();
}

function createProduct(title, embedId = '', position = '') {
	const id = wp([
		'post',
		'create',
		'--post_type=product',
		'--post_status=publish',
		`--post_title=${title}`,
		'--porcelain',
	]);
	if (embedId) {
		wp(['post', 'meta', 'update', id, '_arkid_embed_id', embedId]);
		wp([
			'post',
			'meta',
			'update',
			id,
			'_arkid_embed_url',
			`https://catalogue.arkid.app/e/${embedId}`,
		]);
	}
	if (position) {
		wp(['post', 'meta', 'update', id, '_arkid_embed_position', position]);
	}
	return id;
}

/**
 * The meta of a product that the link is made of.
 *
 * @param {string} id
 * @return {Record<string,string>} Meta by key.
 */
function linkMeta(id) {
	const rows = JSON.parse(
		wp([
			'post',
			'meta',
			'list',
			id,
			'--keys=_arkid_embed_id,_arkid_embed_url,_arkid_embed_position,_arkid_embed_status',
			'--fields=meta_key,meta_value',
			'--format=json',
		])
	);
	return Object.fromEntries(rows.map((r) => [r.meta_key, r.meta_value]));
}

/**
 * Link, change and unlink a viewer from Products → All Products.
 *
 * The API stub (tests/e2e/mu-plugins/arkid-e2e-api-stub.php) lists three
 * viewers here: `e2e-viewer` ("ARkid E2E Viewer", brand ARkid), `e2e-viewer-2`
 * ("Acme E2E Viewer 2", type exp) and `e2e-viewer-3` ("ARkid E2E Viewer 3").
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('Link, change and unlink a viewer from the Products list', () => {
	let ids = [];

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

		wp(['option', 'update', 'arkid_e2e_viewers', '3']);
		ids = {
			// Its name is the name of the first viewer: that one is suggested.
			suggested: createProduct('ARkid E2E Viewer'),
			plain: createProduct('E2E Garden Hose'),
			linked: createProduct(
				'E2E Linked Lamp',
				'e2e-viewer',
				'above_product'
			),
		};
	});

	test.afterEach(() => {
		wp(['post', 'delete', ...Object.values(ids), '--force']);
		wp(['option', 'delete', 'arkid_e2e_viewers']);
	});

	test('links the viewer that the product name suggests, with one confirmation', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'ARkid E2E Viewer');
		await hover(row);
		// Found by what it is, not by its name, which changes with the state.
		const open = row.locator('.arkid-catalogue-link__link-action');
		await expect(open).toHaveText('Link viewer');
		await expect(open).toHaveAccessibleName(
			'Link viewer to “ARkid E2E Viewer”'
		);
		await open.click();

		const dialog = page.locator(DIALOG);
		await expect(dialog).toBeVisible();
		await expect(
			dialog.getByRole('heading', {
				name: 'Link viewer to “ARkid E2E Viewer”',
			})
		).toBeVisible();
		// The viewer its name matches is chosen already.
		await expect(
			dialog.locator('.select2-selection__rendered')
		).toContainText('ARkid');
		await expect(
			dialog.locator('select.arkid-catalogue-link__embed-picker')
		).toHaveValue('e2e-viewer');

		await dialog.getByRole('button', { name: 'Link viewer' }).click();

		await expect(dialog).toBeHidden();
		await expect(open).toHaveText('Change viewer');
		await expect(open).toHaveAccessibleName(
			'Change viewer of “ARkid E2E Viewer”'
		);
		await expect(open).toBeFocused();
		await expect(row.locator('.column-arkid')).toContainText(
			'#1 ARkid E2E Viewer'
		);
		await expect(row.locator('.column-arkid')).toContainText('Linked');

		const notice = page.locator(NOTICE);
		await expect(notice).toContainText(
			'Viewer linked to “ARkid E2E Viewer”.'
		);
		await expect(notice).toHaveClass(/notice-success/);
		await expect(
			notice.getByRole('button', { name: 'Undo' })
		).toBeVisible();

		const meta = linkMeta(ids.suggested);
		expect(meta._arkid_embed_id).toBe('e2e-viewer');
		expect(meta._arkid_embed_url).toContain('e2e-viewer');
	});

	/**
	 * A dialog opened with showModal() is in the browser's top layer, and
	 * selectWoo appends its dropdown to the body, under it. Playwright refuses to
	 * click what another element covers, so this fails when the dropdown is not
	 * kept inside the dialog.
	 */
	test('picks a viewer from the dropdown inside the dialog', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Garden Hose');
		await hover(row);
		await row
			.getByRole('button', { name: 'Link viewer to “E2E Garden Hose”' })
			.click();

		const dialog = page.locator(DIALOG);
		await expect(dialog).toBeVisible();
		// Nothing matches a garden hose, so nothing is chosen, and nothing can be linked yet.
		await expect(
			dialog.getByRole('button', { name: 'Link viewer' })
		).toBeDisabled();

		await dialog.locator('.select2-selection').click();
		const option = dialog
			.locator('.select2-results__option')
			.filter({ hasText: 'Acme E2E Viewer 2' });
		await expect(option).toBeVisible();
		await option.click();

		await expect(
			dialog.getByRole('button', { name: 'Link viewer' })
		).toBeEnabled();
		await dialog.getByRole('button', { name: 'Link viewer' }).click();

		await expect(dialog).toBeHidden();
		expect(linkMeta(ids.plain)._arkid_embed_id).toBe('e2e-viewer-2');
		await expect(
			rowOf(page, 'E2E Garden Hose').locator('.column-arkid')
		).toContainText('Linked');
	});

	test('lists the viewers that match the product first, with a Suggested badge, a thumbnail and the colours', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'ARkid E2E Viewer');
		await hover(row);
		await row
			.getByRole('button', { name: 'Link viewer to “ARkid E2E Viewer”' })
			.click();

		const dialog = page.locator(DIALOG);
		await dialog.locator('.select2-selection').click();

		const options = dialog.locator('.select2-results__option');
		await expect(options).toHaveCount(3);
		// The two ARkid viewers match the name; the Acme one does not.
		await expect(options.nth(0)).toContainText('#1 ARkid E2E Viewer');
		await expect(options.nth(0)).toContainText('Suggested');
		await expect(options.nth(1)).toContainText('Suggested');
		await expect(options.nth(2)).toContainText('Acme');
		await expect(options.nth(2)).not.toContainText('Suggested');

		await expect(
			options.nth(0).locator('img.arkid-catalogue-link__result-image')
		).toHaveAttribute(
			'src',
			'https://cloud.arkid.app/covers/e2e-thumb.png'
		);
		await expect(options.nth(0)).toContainText('MODEL');
		await expect(options.nth(1)).toContainText('PDP');
		await expect(options.nth(2)).toContainText('EXP');
		await expect(
			options.nth(0).getByRole('img', { name: 'Copper Terra: shown' })
		).toBeVisible();
		await expect(
			options.nth(0).getByRole('img', { name: 'Moon Graphite: hidden' })
		).toBeVisible();
	});

	test('searches across brand and product, and filters by brand', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Garden Hose');
		await hover(row);
		await row
			.getByRole('button', { name: 'Link viewer to “E2E Garden Hose”' })
			.click();

		const dialog = page.locator(DIALOG);
		const options = dialog.locator('.select2-results__option');

		await dialog.locator('.select2-selection').click();
		await expect(options).toHaveCount(3);
		await page.keyboard.type('acme viewer');
		await expect(options).toHaveCount(1);
		await expect(options.first()).toContainText('Acme');
		await page.keyboard.press('Escape');

		// Two brands, so the filter is there.
		const brand = dialog.getByLabel('Brand');
		await expect(brand).toBeVisible();
		await expect(brand.locator('option')).toHaveText([
			'All brands',
			'Acme',
			'ARkid',
		]);
		await brand.selectOption('ARkid');

		await dialog.locator('.select2-selection').click();
		await expect(options).toHaveCount(2);
		await expect(options.nth(0)).toContainText('ARkid');
		await expect(options.nth(1)).toContainText('ARkid');
	});

	/**
	 * A product that has a viewer is offered the other viewers of that viewer's
	 * catalogue product, whatever the shop calls it. Viewers 1 and 3 are made
	 * from one catalogue product (the stub gives an even viewer a product of its
	 * own); the lamp's name matches none of them.
	 */
	test("suggests the other viewers of the linked viewer's catalogue product", async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		await row
			.getByRole('button', { name: 'Change viewer of “E2E Linked Lamp”' })
			.click();

		const dialog = page.locator(DIALOG);
		await dialog.locator('.select2-selection').click();

		const options = dialog.locator('.select2-results__option');
		await expect(options).toHaveCount(3);
		await expect(options.nth(0)).toContainText('#1 ARkid E2E Viewer');
		await expect(options.nth(0)).toContainText('Suggested');
		await expect(options.nth(1)).toContainText('#3 ARkid E2E Viewer 3');
		await expect(options.nth(1)).toContainText('Suggested');
		await expect(options.nth(2)).toContainText('#2 Acme E2E Viewer 2');
		await expect(options.nth(2)).not.toContainText('Suggested');
	});

	test('the first Escape closes the dropdown, the second the dialog, and focus goes back', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Garden Hose');
		await hover(row);
		const open = row.getByRole('button', {
			name: 'Link viewer to “E2E Garden Hose”',
		});
		await open.click();

		const dialog = page.locator(DIALOG);
		await dialog.locator('.select2-selection').click();
		await expect(
			dialog.locator('.select2-results__option').first()
		).toBeVisible();

		await page.keyboard.press('Escape');
		await expect(dialog.locator('.select2-results__option')).toHaveCount(0);
		await expect(dialog).toBeVisible();

		await page.keyboard.press('Escape');
		await expect(dialog).toBeHidden();
		await expect(open).toBeFocused();
		expect(linkMeta(ids.plain)._arkid_embed_id).toBeUndefined();
	});

	test('changes the viewer of a linked product, which keeps its position override', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		const open = row.getByRole('button', {
			name: 'Change viewer of “E2E Linked Lamp”',
		});
		await expect(open).toHaveText('Change viewer');
		await open.click();

		const dialog = page.locator(DIALOG);
		const confirm = dialog.getByRole('button', { name: 'Change viewer' });
		// The product's own viewer is chosen, and it is no change.
		await expect(
			dialog.locator('select.arkid-catalogue-link__embed-picker')
		).toHaveValue('e2e-viewer');
		await expect(confirm).toBeDisabled();

		await dialog.locator('.select2-selection').click();
		await dialog
			.locator('.select2-results__option')
			.filter({ hasText: 'Acme E2E Viewer 2' })
			.click();
		await expect(confirm).toBeEnabled();
		await confirm.click();

		await expect(dialog).toBeHidden();
		const meta = linkMeta(ids.linked);
		expect(meta._arkid_embed_id).toBe('e2e-viewer-2');
		expect(meta._arkid_embed_position).toBe('above_product');

		// Undo puts the first viewer back.
		await page
			.locator(NOTICE)
			.getByRole('button', { name: 'Undo' })
			.click();
		await expect(page.locator(NOTICE)).toContainText(
			'The change to “E2E Linked Lamp” was undone.'
		);
		expect(linkMeta(ids.linked)._arkid_embed_id).toBe('e2e-viewer');
		await expect(row.locator('.column-arkid')).toContainText('Linked');
	});

	test('unlinks at once, keeps the position override and can be undone', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		const unlink = row.getByRole('button', {
			name: 'Unlink viewer from “E2E Linked Lamp”',
		});
		await expect(unlink).toHaveText('Unlink viewer');
		await unlink.click();

		const notice = page.locator(NOTICE);
		await expect(notice).toContainText(
			'Viewer unlinked from “E2E Linked Lamp”.'
		);
		await expect(row.locator('.column-arkid')).toContainText('No viewer');
		// Screen readers are told, through WordPress's own live region.
		await expect(page.locator('#a11y-speak-polite')).toHaveText(
			'Viewer unlinked from “E2E Linked Lamp”.'
		);
		await expect(unlink).toBeHidden();
		await expect(
			row.getByRole('button', {
				name: 'Link viewer to “E2E Linked Lamp”',
			})
		).toBeFocused();

		let meta = linkMeta(ids.linked);
		expect(meta._arkid_embed_id).toBeUndefined();
		expect(meta._arkid_embed_url).toBeUndefined();
		expect(meta._arkid_embed_position).toBe('above_product');

		await notice.getByRole('button', { name: 'Undo' }).click();

		await expect(page.locator(NOTICE)).toContainText(
			'The change to “E2E Linked Lamp” was undone.'
		);
		await expect(row.locator('.column-arkid')).toContainText('Linked');
		await expect(
			row.getByRole('button', {
				name: 'Change viewer of “E2E Linked Lamp”',
			})
		).toBeVisible();
		meta = linkMeta(ids.linked);
		expect(meta._arkid_embed_id).toBe('e2e-viewer');
		expect(meta._arkid_embed_position).toBe('above_product');
	});

	test('unlink needs no confirmation but is a POST with the REST nonce', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const requests = [];
		page.on('request', (request) => {
			if (request.url().includes('arkid-catalogue-link')) {
				requests.push({
					method: request.method(),
					nonce: request.headers()['x-wp-nonce'],
					url: request.url(),
				});
			}
		});

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		await row
			.getByRole('button', {
				name: 'Unlink viewer from “E2E Linked Lamp”',
			})
			.click();
		await expect(page.locator(NOTICE)).toContainText('unlinked');

		expect(requests).toHaveLength(1);
		expect(requests[0].method).toBe('POST');
		expect(requests[0].url).toMatch(/\/products\/\d+\/unlink/);
		expect(requests[0].nonce).toMatch(/^[0-9a-f]{10}$/);
	});

	test('a refused link says why in the dialog and keeps it open', async ({
		page,
	}) => {
		await page.route(
			'**/arkid-catalogue-link/v1/products/*/link*',
			(route) =>
				route.fulfill({
					status: 403,
					contentType: 'application/json',
					body: JSON.stringify({
						code: 'arkid_catalogue_link_forbidden',
						message: 'You do not have permission to change this.',
						data: { status: 403 },
					}),
				})
		);
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'ARkid E2E Viewer');
		await hover(row);
		await row
			.getByRole('button', { name: 'Link viewer to “ARkid E2E Viewer”' })
			.click();

		const dialog = page.locator(DIALOG);
		await dialog.getByRole('button', { name: 'Link viewer' }).click();

		await expect(dialog.getByRole('alert')).toContainText(
			'You do not have permission to change this.'
		);
		await expect(dialog).toBeVisible();
		await expect(
			dialog.getByRole('button', { name: 'Link viewer' })
		).toBeEnabled();
		expect(linkMeta(ids.suggested)._arkid_embed_id).toBeUndefined();

		// Another try is allowed once the dialog is opened again.
		await page.keyboard.press('Escape');
		await expect(dialog).toBeHidden();
		await row
			.getByRole('button', { name: 'Link viewer to “ARkid E2E Viewer”' })
			.click();
		await expect(dialog.getByRole('alert')).toBeHidden();
	});

	test('nothing closes the dialog while the request is out, and it is marked busy', async ({
		page,
	}) => {
		let release = () => {};
		const gate = new Promise((resolve) => {
			release = resolve;
		});
		await page.route(
			'**/arkid-catalogue-link/v1/products/*/link*',
			async (route) => {
				await gate;
				await route.continue();
			}
		);
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'ARkid E2E Viewer');
		await hover(row);
		await row.locator('.arkid-catalogue-link__link-action').click();

		const dialog = page.locator(DIALOG);
		const form = dialog.locator('form');
		await expect(form).not.toHaveAttribute('aria-busy', 'true');
		await dialog.getByRole('button', { name: 'Link viewer' }).click();

		// "true", not an empty attribute, which a screen reader reads as false.
		await expect(form).toHaveAttribute('aria-busy', 'true');
		await expect(dialog.getByRole('status')).toHaveText('Saving…');
		await expect(
			dialog.getByRole('button', { name: 'Cancel' })
		).toBeDisabled();

		await page.keyboard.press('Escape');
		await expect(dialog).toBeVisible();

		release();
		await expect(dialog).toBeHidden();
		await expect(form).toHaveAttribute('aria-busy', 'false');
		expect(linkMeta(ids.suggested)._arkid_embed_id).toBe('e2e-viewer');
	});

	test('a failed unlink says so and leaves the viewer on the product', async ({
		page,
	}) => {
		await page.route(
			'**/arkid-catalogue-link/v1/products/*/unlink*',
			(route) => route.abort('failed')
		);
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		const unlink = row.getByRole('button', {
			name: 'Unlink viewer from “E2E Linked Lamp”',
		});
		await unlink.click();

		await expect(page.locator(NOTICE)).toHaveClass(/notice-error/);
		await expect(page.locator(NOTICE)).toContainText(
			'The viewer could not be unlinked.'
		);
		await expect(row.locator('.column-arkid')).toContainText('Linked');
		await expect(unlink).toBeEnabled();
		expect(linkMeta(ids.linked)._arkid_embed_id).toBe('e2e-viewer');
	});

	test('the notice can be dismissed', async ({ page }) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		await row
			.getByRole('button', {
				name: 'Unlink viewer from “E2E Linked Lamp”',
			})
			.click();

		await expect(page.locator(NOTICE)).toBeVisible();
		await page
			.locator(NOTICE)
			.getByRole('button', { name: 'Dismiss this notice.' })
			.click();
		await expect(page.locator(NOTICE)).toHaveCount(0);
	});

	/**
	 * Quick Edit saves a product and builds its row again in an Ajax request that
	 * has no current screen. The row must keep its actions, which still work.
	 */
	test('keeps the actions on a row that Quick Edit builds again', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Linked Lamp');
		await hover(row);
		await row.getByRole('button', { name: /^Quick edit/i }).click();

		const editor = page.locator(`#edit-${ids.linked}`);
		await expect(editor).toBeVisible();
		await editor.getByRole('button', { name: 'Update' }).click();
		await expect(editor).toBeHidden();

		const again = rowOf(page, 'E2E Linked Lamp');
		await expect(again.locator('.column-arkid')).toContainText('Linked');
		await hover(again);
		const unlink = again.getByRole('button', {
			name: 'Unlink viewer from “E2E Linked Lamp”',
		});
		await expect(unlink).toBeVisible();
		await expect(
			again.getByRole('button', {
				name: 'Change viewer of “E2E Linked Lamp”',
			})
		).toBeVisible();

		await unlink.click();
		await expect(page.locator(NOTICE)).toContainText('unlinked');
		expect(linkMeta(ids.linked)._arkid_embed_id).toBeUndefined();
	});
});

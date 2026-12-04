const { test, expect } = require('@playwright/test');
const { wp } = require('../helpers');

const VIEWERS = '/wp-admin/admin.php?page=arkid-viewers';
const OVERVIEW = '/wp-admin/admin.php?page=arkid-overview';
const PRODUCTS = '/wp-admin/edit.php?post_type=product';
const DIALOG = '#arkid-catalogue-link-link-dialog';
const NOTICE = '.arkid-catalogue-link__list-notice';

const LOUNGER = '761023ba-4d2e-11f1-fc62-0000000000a1';
const GRAPHITE = '8dae23b3-4d59-11f1-88ee-7e3b4ee7b7d2';

/**
 * What reached the stubbed API as a POST, oldest first.
 *
 * @return {Array<Object>} The bodies.
 */
function posts() {
	return JSON.parse(
		wp([
			'eval',
			`echo wp_json_encode( get_option( 'arkid_e2e_posts', array() ) );`,
		])
	);
}

function resetStub() {
	wp([
		'eval',
		`foreach ( array( 'arkid_e2e_catalogue', 'arkid_e2e_post', 'arkid_e2e_posts', 'arkid_e2e_created', 'arkid_e2e_look', 'arkid_e2e_looks', 'arkid_e2e_puts', 'arkid_e2e_viewers' ) as $name ) { delete_option( $name ); }`,
	]);
}

function createProduct(title) {
	return wp([
		'post',
		'create',
		'--post_type=product',
		'--post_status=publish',
		`--post_title=${title}`,
		'--porcelain',
	]);
}

function embedIdOf(id) {
	try {
		return wp(['post', 'meta', 'get', id, '_arkid_embed_id']);
	} catch {
		return '';
	}
}

function rowOf(page, title) {
	return page.locator('#the-list tr').filter({
		has: page.getByRole('link', { name: title, exact: true }),
	});
}

/**
 * The dialog that creates a viewer.
 *
 * @param {import('@playwright/test').Page} page
 */
function wizard(page) {
	return page.getByRole('dialog', { name: /^Create a viewer/ });
}

/**
 * Make a model of the catalogue the one to create: its type, its brand and itself.
 *
 * @param {import('@playwright/test').Locator} box
 * @param {string}                             kind  `pdp`, `exp` or `asm`.
 * @param {string}                             brand The brand's name.
 * @param {string}                             model The model's id.
 */
async function choose(box, kind, brand, model) {
	await box.locator(`input[type="radio"][value="${kind}"]`).check();
	await box.getByLabel('Brand', { exact: true }).selectOption(brand);
	await box.getByLabel('Model', { exact: true }).selectOption(model);
}

/**
 * Create a viewer from the catalogue, and the other ways to make one: the
 * "Add viewer" button of the viewer list and the Overview, the "Create new
 * viewer" button of the Products list's dialog and of the product edit screen.
 *
 * The API stub (tests/e2e/mu-plugins/arkid-e2e-api-stub.php) lists, with
 * `arkid_e2e_catalogue=rich`, "E2E Product" and "E2E Lounger" (ARkid, products),
 * "E2E Chair" (Acme, a product) and "E2E Room" (Acme, an experience whose
 * design fixes the environment). It keeps what a POST makes and lists the bodies
 * it got in `arkid_e2e_posts`. It never makes a request to ARkid.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('Create a viewer from the ARkid catalogue', () => {
	let products = [];

	test.beforeEach(async ({ page }) => {
		resetStub();
		wp(['option', 'update', 'arkid_e2e_catalogue', 'rich']);
		products = [];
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
		if (products.length) {
			wp(['post', 'delete', ...products, '--force']);
		}
		resetStub();
	});

	test('makes a viewer from the viewer list, after asking whether it may count against the plan', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const add = page.getByRole('button', { name: 'Add viewer' });
		await add.click();

		const box = wizard(page);
		await expect(box).toBeVisible();
		await expect(
			box.getByRole('heading', { name: 'Create a viewer', level: 1 })
		).toBeVisible();
		await expect(
			box.getByText(
				'Creating a viewer can count against your ARkid plan.'
			)
		).toBeVisible();

		// Nothing is chosen for a viewer that is for no product, and so nothing is made yet.
		await expect(
			box.getByRole('button', { name: 'Continue' })
		).toBeDisabled();
		await expect(box.getByLabel('Model', { exact: true })).toBeDisabled();

		// The type with no models cannot be chosen; the others say how many there are.
		await expect(box.locator('input[value="asm"]')).toBeDisabled();
		await expect(box.getByText('0 models available')).toBeVisible();
		await expect(box.getByText('3 models available')).toBeVisible();
		await expect(box.getByText('1 model available')).toBeVisible();

		await choose(box, 'pdp', 'ARkid', LOUNGER);
		// Both colours of the model, shown, and the look the account starts with.
		await expect(
			box.getByRole('checkbox', { name: 'Copper Terra' })
		).toBeChecked();
		await expect(
			box.getByRole('checkbox', { name: 'Moon Graphite' })
		).toBeChecked();
		await expect(box.getByLabel('Background colour A')).toHaveValue(
			'#ffffff'
		);
		await expect(box.getByLabel('Environment')).toHaveValue('env9');
		await expect(
			box.locator('.arkid-catalogue-link__create-image')
		).toBeVisible();

		// Hide one colour and change the environment: that is what is made.
		await box.getByRole('checkbox', { name: 'Copper Terra' }).uncheck();
		await box.getByLabel('Environment').selectOption('env0');
		await box.getByRole('button', { name: 'Continue' }).click();

		await expect(
			box.getByRole('heading', { name: 'Create this viewer?' })
		).toBeFocused();
		await expect(
			box.locator('dd').filter({ hasText: 'ARkid E2E Lounger' })
		).toBeVisible();
		await expect(
			box.locator('dd').filter({ hasText: 'Moon Graphite' })
		).toBeVisible();
		await expect(
			box.getByText(
				'Creating this viewer counts against your ARkid plan.'
			)
		).toBeVisible();
		await expect(
			box.getByText('It is not linked to a product.')
		).toBeVisible();
		expect(posts()).toHaveLength(0);

		await box.getByRole('button', { name: 'Create viewer' }).click();

		await expect(
			box.getByRole('heading', { name: 'The viewer was created' })
		).toBeVisible();
		await expect(box.locator('.components-notice.is-success')).toHaveText(
			/Created the viewer “ARkid E2E Lounger”\./
		);

		const sent = posts();
		expect(sent).toHaveLength(1);
		expect(sent[0]).toEqual({
			product_id: LOUNGER,
			name: 'Created via WooCommerce extension',
			variants: [GRAPHITE],
			color_a: '#ffffff',
			color_b: '#ededed',
			environment: 'env0',
		});

		// Closing it shows the list with the new viewer on it, and not linked.
		await box.getByRole('button', { name: 'Close' }).first().click();
		await expect(wizard(page)).toBeHidden();
		await expect(page.locator('#the-list tr')).toHaveCount(2);
		const created = page
			.locator('#the-list tr')
			.filter({ hasText: 'E2E Lounger' });
		await expect(created).toBeVisible();
		await expect(created).toContainText(
			'Created via WooCommerce extension'
		);
	});

	test('is offered on the Overview too, and closes without making anything', async ({
		page,
	}) => {
		await page.goto(OVERVIEW);
		const add = page.getByRole('button', { name: 'Add viewer' });
		await add.click();

		const box = wizard(page);
		await expect(box).toBeVisible();
		await page.keyboard.press('Escape');

		await expect(box).toBeHidden();
		await expect(add).toBeFocused();
		expect(posts()).toHaveLength(0);
	});

	test('does not let what the design of a model fixes be set', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		await page.getByRole('button', { name: 'Add viewer' }).click();
		const box = wizard(page);

		await choose(
			box,
			'exp',
			'Acme',
			'761023ba-4d2e-11f1-fc62-0000000000b1'
		);

		await expect(box.getByLabel('Environment')).toBeDisabled();
		await expect(box.getByLabel('Background colour A')).toBeEnabled();
		await expect(
			box.getByText('Set by the design of the viewer.')
		).toBeVisible();
	});

	test('says a plan with no room as text, and makes nothing', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_post', '402']);
		await page.goto(VIEWERS);
		await page.getByRole('button', { name: 'Add viewer' }).click();
		const box = wizard(page);
		await choose(box, 'pdp', 'ARkid', LOUNGER);
		await box.getByRole('button', { name: 'Continue' }).click();

		await box.getByRole('button', { name: 'Create viewer' }).click();

		// Back at the form, with what was said.
		const notice = box.locator('.components-notice.is-error');
		await expect(notice).toBeVisible();
		await expect(notice).toContainText(
			'Your ARkid plan does not allow another viewer.'
		);
		await expect(notice).toContainText(
			'Your plan allows 10 products. Upgrade now'
		);
		// Text, never markup: no link and no script came with it.
		await expect(notice.locator('a, script')).toHaveCount(0);
		expect(
			await page.evaluate(() => window.__arkidInjected)
		).toBeUndefined();
		await expect(
			box.getByRole('button', { name: 'Continue' })
		).toBeEnabled();

		// Nothing was made, and a second try asks again.
		await expect(page.locator('#the-list tr')).toHaveCount(1);
		wp(['option', 'delete', 'arkid_e2e_post']);
		await box.getByRole('button', { name: 'Continue' }).click();
		await box.getByRole('button', { name: 'Create viewer' }).click();
		await expect(
			box.getByRole('heading', { name: 'The viewer was created' })
		).toBeVisible();
		expect(posts()).toHaveLength(2);
	});

	test('says the viewer may exist when ARkid does not confirm it, and where to look first', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_post', '503']);
		await page.goto(VIEWERS);
		await page.getByRole('button', { name: 'Add viewer' }).click();
		const box = wizard(page);
		await choose(box, 'pdp', 'ARkid', LOUNGER);
		await box.getByRole('button', { name: 'Continue' }).click();

		await box.getByRole('button', { name: 'Create viewer' }).click();

		// Not "try again in a moment": a second try can make a second viewer.
		const notice = box.locator('.components-notice.is-error');
		await expect(notice).toBeVisible();
		await expect(notice).toContainText('may have been created');
		await expect(notice).toContainText('WooCommerce → ARkid Viewers');
		await expect(notice).not.toContainText('Try again in a moment');
		await expect(
			box.getByRole('button', { name: 'Continue' })
		).toBeEnabled();
		expect(posts()).toHaveLength(1);
	});

	test('makes a viewer from the Products list and links it to the product at once', async ({
		page,
	}) => {
		products.push(createProduct('E2E Lounger'));
		await page.goto(PRODUCTS);

		const row = rowOf(page, 'E2E Lounger');
		await row.hover();
		const open = row.locator('.arkid-catalogue-link__link-action');
		await open.click();
		const dialog = page.locator(DIALOG);
		await expect(dialog).toBeVisible();
		await dialog.getByRole('button', { name: 'Create new viewer' }).click();

		// The one dialog goes and the other takes its place, for the same product.
		await expect(dialog).toBeHidden();
		const box = wizard(page);
		await expect(
			box.getByRole('heading', {
				name: 'Create a viewer for “E2E Lounger”',
				level: 1,
			})
		).toBeVisible();
		// The model its name matches is chosen, with its type and brand.
		await expect(box.locator('input[value="pdp"]')).toBeChecked();
		await expect(box.getByLabel('Brand', { exact: true })).toHaveValue(
			'ARkid'
		);
		await expect(box.getByLabel('Model', { exact: true })).toHaveValue(
			LOUNGER
		);
		await expect(
			box.getByRole('button', { name: 'ARkid E2E Lounger' })
		).toBeVisible();

		await box.getByRole('button', { name: 'Continue' }).click();
		await expect(
			box.getByText('It is linked to “E2E Lounger” at once.')
		).toBeVisible();
		await box.getByRole('button', { name: 'Create viewer' }).click();

		await expect(box).toBeHidden();
		await expect(row.locator('.column-arkid')).toContainText('E2E Lounger');
		await expect(row.locator('.column-arkid')).toContainText('Linked');
		const notice = page.locator(NOTICE);
		await expect(notice).toContainText(
			'Viewer created and linked to “E2E Lounger”.'
		);
		await expect(
			notice.getByRole('button', { name: 'Undo' })
		).toBeVisible();
		expect(embedIdOf(products[0])).toBe('e2e-created-1');
		expect(posts()).toHaveLength(1);
		await expect(open).toBeFocused();
	});

	/**
	 * A viewer that was made is real, and counts. When the link to the product
	 * fails, the retry links that viewer; it never makes another.
	 */
	test('links the viewer it made when the first link failed, and never makes a second one', async ({
		page,
	}) => {
		products.push(createProduct('E2E Lounger'));
		await page.goto(PRODUCTS);
		await page.route(
			'**/arkid-catalogue-link/v1/products/*/link*',
			(route) =>
				route.fulfill({
					status: 500,
					contentType: 'application/json',
					body: JSON.stringify({
						code: 'internal_server_error',
						message: 'The server fell over.',
					}),
				})
		);

		const row = rowOf(page, 'E2E Lounger');
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		await page
			.locator(DIALOG)
			.getByRole('button', { name: 'Create new viewer' })
			.click();
		const box = wizard(page);
		await box.getByRole('button', { name: 'Continue' }).click();
		await box.getByRole('button', { name: 'Create viewer' }).click();

		await expect(
			box.getByRole('heading', {
				name: 'A viewer is waiting for this product',
			})
		).toBeVisible();
		await expect(box.locator('.components-notice.is-error')).toContainText(
			'The viewer exists, but it could not be linked to “E2E Lounger”: The server fell over.'
		);
		expect(embedIdOf(products[0])).toBe('');
		expect(posts()).toHaveLength(1);

		// The dialog is closed and opened again: it finds the viewer that was made.
		await box.getByRole('button', { name: 'Close' }).first().click();
		await expect(box).toBeHidden();
		await page.unroute('**/arkid-catalogue-link/v1/products/*/link*');
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		await page
			.locator(DIALOG)
			.getByRole('button', { name: 'Create new viewer' })
			.click();
		await expect(
			wizard(page).getByRole('heading', {
				name: 'A viewer is waiting for this product',
			})
		).toBeVisible();
		await expect(
			wizard(page).getByText('ARkid E2E Lounger').first()
		).toBeVisible();

		await wizard(page).getByRole('button', { name: 'Link viewer' }).click();

		await expect(wizard(page)).toBeHidden();
		await expect(page.locator(NOTICE)).toContainText(
			'Viewer created and linked to “E2E Lounger”.'
		);
		expect(embedIdOf(products[0])).toBe('e2e-created-1');
		expect(posts()).toHaveLength(1);
	});

	test('makes a viewer for the product edit screen, which is linked when the product is updated', async ({
		page,
	}) => {
		const id = createProduct('E2E Lounger');
		products.push(id);
		await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

		await page
			.locator('#arkid-catalogue-link-metabox')
			.getByRole('button', { name: 'Create new viewer' })
			.click();
		const box = wizard(page);
		await expect(
			box.getByRole('heading', {
				name: 'Create a viewer for “E2E Lounger”',
				level: 1,
			})
		).toBeVisible();
		await box.getByRole('button', { name: 'Continue' }).click();
		await expect(
			box.getByText(
				'It is chosen for “E2E Lounger” and linked when you update the product.'
			)
		).toBeVisible();
		await box.getByRole('button', { name: 'Create viewer' }).click();
		await expect(
			box.getByText(
				'It is chosen for this product. It is linked when you update the product.'
			)
		).toBeVisible();
		await box.getByRole('button', { name: 'Close' }).first().click();

		// The picker has it, with its picture and colours, as if it had been picked.
		const picker = page.locator('#arkid_catalogue_link_embed_id');
		await expect(picker).toHaveValue('e2e-created-1');
		await expect(
			page.locator(
				'#arkid-catalogue-link-metabox .select2-selection__rendered'
			)
		).toContainText('E2E Lounger');
		await expect(
			page.locator(
				'#arkid-catalogue-link-metabox .arkid-catalogue-link__remove-viewer'
			)
		).toBeVisible();
		await expect(
			page.locator(
				'#arkid-catalogue-link-metabox .arkid-catalogue-link__embed-colors'
			)
		).toBeVisible();
		// Nothing is linked before the product is saved.
		expect(embedIdOf(id)).toBe('');
		const remembered = await page.evaluate(() =>
			window.sessionStorage.getItem('arkid-catalogue-link:created')
		);
		expect(remembered).toContain('e2e-created-1');

		await page.locator('#publish').click();
		await expect(
			page.locator('#message, .notice-success').first()
		).toBeVisible();

		expect(embedIdOf(id)).toBe('e2e-created-1');
		expect(posts()).toHaveLength(1);
		// Saved with it: nothing is left to offer.
		expect(
			await page.evaluate(() =>
				window.sessionStorage.getItem('arkid-catalogue-link:created')
			)
		).toBeNull();
	});

	test('finds the viewer that was made for a product the edit screen was left without saving', async ({
		page,
	}) => {
		const id = createProduct('E2E Lounger');
		products.push(id);
		await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
		await page
			.locator('#arkid-catalogue-link-metabox')
			.getByRole('button', { name: 'Create new viewer' })
			.click();
		let box = wizard(page);
		await box.getByRole('button', { name: 'Continue' }).click();
		await box.getByRole('button', { name: 'Create viewer' }).click();
		await expect(
			box.getByRole('heading', { name: 'The viewer was created' })
		).toBeVisible();

		// Reloaded without saving: the product still has no viewer.
		await page.reload();
		page.once('dialog', (confirm) => confirm.accept());
		await page
			.locator('#arkid-catalogue-link-metabox')
			.getByRole('button', { name: 'Create new viewer' })
			.click();

		box = wizard(page);
		await expect(
			box.getByRole('heading', {
				name: 'A viewer is waiting for this product',
			})
		).toBeVisible();
		await box.getByRole('button', { name: 'Use this viewer' }).click();
		await expect(
			page.locator('#arkid_catalogue_link_embed_id')
		).toHaveValue('e2e-created-1');
		expect(posts()).toHaveLength(1);
	});

	test('cannot go on with a background colour that is not one', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		await page.getByRole('button', { name: 'Add viewer' }).click();
		const box = wizard(page);
		await choose(box, 'pdp', 'ARkid', LOUNGER);

		await box.getByLabel('Background colour A').fill('red');

		await expect(
			box.getByText('Enter a colour as #rrggbb or #rgb.')
		).toBeVisible();
		await expect(
			box.getByRole('button', { name: 'Continue' })
		).toBeDisabled();
	});
});

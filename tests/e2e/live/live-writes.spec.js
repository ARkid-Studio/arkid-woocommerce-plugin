const { test, expect } = require('@playwright/test');
const { wp } = require('../helpers');

const VIEWERS = '/wp-admin/admin.php?page=arkid-viewers';
const PRODUCTS = '/wp-admin/edit.php?post_type=product';
const DIALOG = '#arkid-catalogue-link-link-dialog';
const NOTICE = '.arkid-catalogue-link__list-notice';

const NO_VIEWER = '00000000-0000-1000-8000-000000000000';
const HOOK = 'arkid_catalogue_link_fill_embedder_url';

/**
 * What the plugin sent to ARkid and what came back, oldest first, as the
 * recorder (mu-plugins/arkid-live-recorder.php) wrote it down.
 *
 * @return {Array<{method: string, path: string, query: string, sent: *, status: number, body: *}>} The exchanges.
 */
function exchanges() {
	return JSON.parse(
		wp([
			'eval',
			`echo wp_json_encode( get_option( 'arkid_live_log', array() ) );`,
		])
	);
}

/**
 * The writes among them.
 */
function writes() {
	return exchanges().filter((x) => x.method !== 'GET');
}

function resetLog() {
	wp(['eval', `delete_option( 'arkid_live_log' );`]);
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

/**
 * The row of a viewer on the list, by the name of its product and, where a
 * product has two viewers, its note.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          name
 */
function viewerRow(page, name) {
	return page.locator('#the-list tr').filter({ hasText: name });
}

function rowOf(page, title) {
	return page.locator('#the-list tr').filter({
		has: page.getByRole('link', { name: title, exact: true }),
	});
}

/**
 * The page address jobs that are waiting, as the hand-over queues them.
 *
 * @return {number} How many.
 */
function queuedAddresses() {
	return JSON.parse(
		wp([
			'action-scheduler',
			'action',
			'list',
			`--hook=${HOOK}`,
			'--status=pending',
			'--format=json',
		]) || '[]'
	).length;
}

/**
 * Run the queued page address jobs as Action Scheduler does.
 */
function runAddresses() {
	wp(['action-scheduler', 'run', `--hooks=${HOOK}`]);
}

/**
 * Every spec here talks to ARkid for real, through the plugin's server. The
 * browser is kept from loading ARkid's viewer and pictures: that is not what is
 * tested, and a page of the viewer is no business of a write.
 *
 * The API key is ARkid's public fixture test key. ARkid answers it from
 * fixtures and stores nothing: a write is answered with the viewer as it would
 * be, and a later read shows the viewer as it was. So these specs look at what
 * went out and what came back (the recorder), and at what the screen says about
 * it, and never expect a reload to show a write.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme.
 */
test.describe('Writes to the live ARkid API', () => {
	let products = [];

	test.beforeEach(async ({ page }) => {
		products = [];
		resetLog();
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
		wp([
			'eval',
			`as_unschedule_all_actions( '${HOOK}' ); as_unschedule_all_actions( 'arkid_catalogue_link_refresh_product' );`,
		]);
		resetLog();
	});

	test('lists the viewers of the account that ARkid answers for', async ({
		page,
	}) => {
		await page.goto(VIEWERS);

		await expect(page.locator('#the-list tr')).toHaveCount(8);
		await expect(viewerRow(page, 'Fame - New Generation')).toBeVisible();
		expect(writes()).toEqual([]);
		const reads = exchanges();
		expect(reads.length).toBeGreaterThan(0);
		expect(new Set(reads.map((x) => x.status))).toEqual(new Set([200]));
	});

	test('a colour dot is one write of the colours, and what ARkid answers is what the dots show', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const colors = viewerRow(page, 'Fame - New Generation').locator(
			'.column-colors'
		);

		await colors
			.getByRole('button', { name: 'Moon Graphite', pressed: true })
			.click();
		await expect.poll(() => writes().length).toBe(1);

		const [put] = writes();
		expect(put.method).toBe('PUT');
		expect(put.path).toMatch(
			/^\/api\/ecom\/embed\/6574d6b9-db68-11f1-d179-937dd7b48e22$/
		);
		expect(put.query).toBe('source=woocommerce');
		expect(put.status).toBe(200);
		// The shown colours in display order, and nothing but them.
		expect(Object.keys(put.sent)).toEqual(['variants']);
		expect(put.sent.variants).toHaveLength(5);
		expect(put.body.variants).toEqual(put.sent.variants);

		await expect(
			colors.getByRole('button', { name: 'Moon Graphite', pressed: false })
		).toBeVisible();
		await expect(
			colors.getByRole('button', { name: 'Copper Terra', pressed: true })
		).toBeVisible();

		// ARkid stores nothing for this key: a reload shows the viewer as it was.
		await page.reload();
		await expect(
			viewerRow(page, 'Fame - New Generation')
				.locator('.column-colors')
				.getByRole('button', { name: 'Moon Graphite', pressed: true })
		).toBeVisible();
	});

	test('Edit look sends only what changed, in the form ARkid takes, and shows what ARkid answered', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		await viewerRow(page, 'Fame - New Generation')
			.getByRole('button', { name: /^Edit look of/ })
			.click();
		const box = page.getByRole('dialog', { name: /^Edit look/ });
		await expect(box).toBeVisible();
		await expect(box.getByLabel('Environment')).toHaveValue('env13');

		await box.getByRole('checkbox', { name: 'Moon Graphite' }).uncheck();
		// ARkid takes `#rrggbb` only: the form takes the short form and spells it out.
		await box.getByLabel('Background colour A').fill('#F0A');
		await box.getByLabel('Background colour B').fill('#102030');
		await box.getByLabel('Environment').selectOption('env0');
		await box.getByRole('button', { name: 'Save changes' }).click();

		await expect(box.locator('.components-notice.is-success')).toContainText(
			'Saved.'
		);
		const [put] = writes();
		expect(put.status).toBe(200);
		expect(put.sent).toMatchObject({
			color_a: '#ff00aa',
			color_b: '#102030',
			environment: 'env0',
		});
		expect(put.sent.variants).toHaveLength(5);
		expect(put.body).toMatchObject({
			color_a: '#ff00aa',
			color_b: '#102030',
			environment: 'env0',
		});
		await expect(box.getByLabel('Background colour A')).toHaveValue(
			'#ff00aa'
		);
		await expect(box.getByLabel('Environment')).toHaveValue('env0');
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();

		// A second save has nothing to send, so nothing goes out.
		expect(writes()).toHaveLength(1);
	});

	test('makes a viewer from the catalogue and says what ARkid answered', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		await page.getByRole('button', { name: 'Add viewer' }).click();
		const box = page.getByRole('dialog', { name: /^Create a viewer/ });
		await expect(box).toBeVisible();

		await box.locator('input[type="radio"][value="pdp"]').check();
		await box.getByLabel('Brand', { exact: true }).selectOption('Maxi-Cosi');
		await box
			.getByLabel('Model', { exact: true })
			.selectOption('761023ba-4d2e-11f1-fc62-e0c83dd5547a');
		await box.getByLabel('Background colour A').fill('#abc');
		await box.getByLabel('Environment').selectOption('env0');
		await box.getByRole('button', { name: 'Continue' }).click();
		await box.getByRole('button', { name: 'Create viewer' }).click();

		await expect(
			box.getByRole('heading', { name: 'The viewer was created' })
		).toBeVisible();
		await expect(box.locator('.components-notice.is-success')).toContainText(
			'Created the viewer'
		);

		const [post] = writes();
		expect(post.method).toBe('POST');
		expect(post.path).toBe('/api/ecom/embed');
		expect(post.status).toBe(201);
		expect(post.sent).toMatchObject({
			product_id: '761023ba-4d2e-11f1-fc62-e0c83dd5547a',
			name: 'Created via WooCommerce extension',
			color_a: '#aabbcc',
			environment: 'env0',
		});
		expect(post.sent.variants).toHaveLength(6);
		expect(post.body.embed_id).toMatch(
			/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/
		);
		expect(post.body.color_a).toBe('#aabbcc');
		expect(writes()).toHaveLength(1);
	});

	test('creates a viewer from the Products list and links it, and a viewer ARkid cannot read back is said to be missing', async ({
		page,
	}) => {
		products.push(createProduct('Fame New Generation'));
		await page.goto(PRODUCTS);
		const row = rowOf(page, 'Fame New Generation');
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		const dialog = page.locator(DIALOG);
		await dialog.getByRole('button', { name: 'Create new viewer' }).click();
		const box = page.getByRole('dialog', { name: /^Create a viewer/ });
		await expect(box.getByLabel('Model', { exact: true })).toHaveValue(
			'761023ba-4d2e-11f1-fc62-e0c83dd5547a'
		);
		await box.getByRole('button', { name: 'Continue' }).click();
		await box.getByRole('button', { name: 'Create viewer' }).click();
		await expect(box).toBeHidden();

		const [post] = writes();
		expect(post.status).toBe(201);
		// The viewer is linked by the id ARkid gave it. ARkid keeps nothing for
		// this key, so the read that follows the link finds no such viewer.
		expect(embedIdOf(products[0])).toBe(post.body.embed_id);
		const notice = page.locator(NOTICE);
		await expect(notice).toBeVisible();
		const reads = exchanges().filter(
			(x) => x.method === 'GET' && x.path.endsWith(post.body.embed_id)
		);
		expect(reads.map((x) => x.status)).toEqual([404]);
		await expect(row.locator('.column-arkid')).toContainText(/missing/i);
	});

	test('links a viewer, hands over the page address once the job runs, and a replaced viewer is given the page and the old one left alone', async ({
		page,
	}) => {
		products.push(createProduct('Fame New Generation'));
		const permalink = wp(['post', 'url', products[0]]);
		await page.goto(PRODUCTS);
		const row = rowOf(page, 'Fame New Generation');
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		const dialog = page.locator(DIALOG);
		await expect(
			dialog.locator('select.arkid-catalogue-link__embed-picker')
		).toHaveValue('6574d6b9-db68-11f1-d179-937dd7b48e22');
		await dialog.getByRole('button', { name: 'Link viewer' }).click();
		await expect(dialog).toBeHidden();
		await expect(row.locator('.column-arkid')).toContainText('Linked');

		// The link sends nothing; the page address waits in the queue.
		expect(embedIdOf(products[0])).toBe(
			'6574d6b9-db68-11f1-d179-937dd7b48e22'
		);
		expect(writes()).toEqual([]);
		expect(queuedAddresses()).toBe(1);

		runAddresses();
		let sent = writes();
		expect(sent).toHaveLength(1);
		expect(sent[0].path).toBe(
			'/api/ecom/embed/6574d6b9-db68-11f1-d179-937dd7b48e22'
		);
		expect(sent[0].sent).toEqual({ embedder_url: permalink });
		expect(sent[0].status).toBe(200);
		expect(sent[0].body.embedder_url).toBe(permalink);
		expect(queuedAddresses()).toBe(0);

		// Replace it with another viewer that has no address.
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		await dialog.locator('.select2-selection').click();
		await dialog
			.locator('.select2-results__option')
			.filter({ hasText: 'Toucan 3-in-1 Learning Tower' })
			.click();
		await dialog.getByRole('button', { name: 'Change viewer' }).click();
		await expect(dialog).toBeHidden();
		expect(embedIdOf(products[0])).toBe(
			'3e69f23a-db68-11f1-99cb-f4a2b601f7e7'
		);
		expect(queuedAddresses()).toBe(1);

		runAddresses();
		sent = writes();
		expect(sent).toHaveLength(2);
		expect(sent[1].path).toBe(
			'/api/ecom/embed/3e69f23a-db68-11f1-99cb-f4a2b601f7e7'
		);
		expect(sent[1].sent).toEqual({ embedder_url: permalink });
		expect(sent[1].status).toBe(200);

		// A viewer that has a page address already is never written to.
		await row.hover();
		await row.locator('.arkid-catalogue-link__link-action').click();
		await dialog.locator('.select2-selection').click();
		await dialog
			.locator('.select2-results__option')
			.filter({ hasText: 'Oak only?' })
			.click();
		await dialog.getByRole('button', { name: 'Change viewer' }).click();
		await expect(dialog).toBeHidden();
		expect(embedIdOf(products[0])).toBe(
			'3d722a3b-7db1-11ef-46db-3f52296df50d'
		);
		expect(queuedAddresses()).toBe(0);
		runAddresses();
		expect(writes()).toHaveLength(2);
	});

	test('saving a product with a viewer chosen in its meta box queues the page address the same way', async ({
		page,
	}) => {
		products.push(createProduct('Toucan 3-in-1 Learning Tower'));
		const permalink = wp(['post', 'url', products[0]]);
		await page.goto(`/wp-admin/post.php?post=${products[0]}&action=edit`);
		const box = page.locator('#arkid-catalogue-link-metabox');
		await expect(box).toBeVisible();

		await box.locator('.select2-selection').click();
		await page
			.locator('.select2-results__option')
			.filter({ hasText: 'Toucan 3-in-1 Learning Tower' })
			.first()
			.click();
		await page.locator('#publish').click();
		await expect(page.locator('#message.updated')).toBeVisible();

		expect(embedIdOf(products[0])).toBe(
			'3e69f23a-db68-11f1-99cb-f4a2b601f7e7'
		);
		expect(writes()).toEqual([]);
		expect(queuedAddresses()).toBe(1);

		runAddresses();
		const [put] = writes();
		expect(put.path).toBe(
			'/api/ecom/embed/3e69f23a-db68-11f1-99cb-f4a2b601f7e7'
		);
		expect(put.sent).toEqual({ embedder_url: permalink });
		expect(put.status).toBe(200);
	});

	test.describe('what ARkid refuses, as the browser meets it', () => {
		/**
		 * Call a route of the plugin the way its scripts do, with the nonce of the
		 * page, and give back what it answered.
		 *
		 * @param {import('@playwright/test').Page} page
		 * @param {string}                          path The route after the namespace.
		 * @param {Object}                          data The body.
		 * @return {Promise<{status: number, body: *}>} The answer.
		 */
		async function call(page, path, data) {
			await page.goto(VIEWERS);
			// The page reads the viewers; what is of interest is what the route does.
			resetLog();
			return page.evaluate(
				async ({ route, body }) => {
					const settings = window.arkidCatalogueLinkAdmin;
					const response = await window.fetch(
						settings.restUrl.replace(/\/embeds$/, '') + route,
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': settings.nonce,
							},
							body: JSON.stringify(body),
						}
					);
					return {
						status: response.status,
						body: await response.json(),
					};
				},
				{ route: path, body: data }
			);
		}

		test('a viewer that ARkid does not have is a 404 in words', async ({
			page,
		}) => {
			const answer = await call(page, `/embeds/${NO_VIEWER}`, {
				color_a: '#111111',
			});

			expect(answer.status).toBe(404);
			expect(answer.body.message).toBe(
				'That viewer does not exist in your ARkid account.'
			);
			expect(writes()).toEqual([]);
		});

		test('an environment ARkid does not offer is a 422 on that field, before anything is written', async ({
			page,
		}) => {
			const answer = await call(
				page,
				'/embeds/6574d6b9-db68-11f1-d179-937dd7b48e22',
				{ environment: 'nope' }
			);

			expect(answer.status).toBe(422);
			expect(answer.body.data.errors).toEqual({
				environment: 'That is not an environment ARkid offers.',
			});
			expect(writes()).toEqual([]);
		});

		test('a colour of three digits is refused by the route, and ARkid is not asked', async ({
			page,
		}) => {
			const answer = await call(
				page,
				'/embeds/6574d6b9-db68-11f1-d179-937dd7b48e22',
				{ color_a: '#abc' }
			);

			expect(answer.status).toBe(400);
			expect(answer.body.code).toBe('rest_invalid_param');
			expect(exchanges()).toEqual([]);
		});
	});
});

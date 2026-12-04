const { test, expect } = require('@playwright/test');
const { setPosition, wp } = require('../helpers');

const fixtures = require('../.auth/fixtures.json');

const REMOVE = '.arkid-catalogue-link__remove-viewer';
const POSITION = '#arkid_catalogue_link_position';

/**
 * The product edit screen's meta box.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('product meta box', () => {
	/**
	 * `hidden` is an attribute the browser styles with `display: none` — but only
	 * from its own stylesheet, which any author `display` rule beats. The button
	 * had `display: inline-block`, so "Remove viewer" sat under an empty picker,
	 * offering to remove nothing.
	 */
	test('hides "Remove viewer" when the product has no viewer', async ({
		page,
	}) => {
		const id = wp([
			'post',
			'create',
			'--post_type=product',
			'--post_status=publish',
			'--post_title=E2E No viewer',
			'--porcelain',
		]);

		try {
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
			await expect(
				page.locator('#arkid-catalogue-link-metabox')
			).toBeVisible();
			await expect(page.locator(REMOVE)).toBeHidden();
		} finally {
			wp(['post', 'delete', id, '--force']);
		}
	});

	// The other half: the fix must hide the button when it should be hidden, not
	// always.
	test('shows "Remove viewer" when the product has a viewer', async ({
		page,
	}) => {
		await page.goto(
			`/wp-admin/post.php?post=${fixtures.withViewer}&action=edit`
		);
		await expect(page.locator(REMOVE)).toBeVisible();
	});

	/**
	 * Removing a viewer used to delete the position override together with the
	 * link, so a merchant who unlinked a viewer and picked another one lost a
	 * deliberate "Button only" or "Above product" choice without noticing. This
	 * goes through the real form: the select still posts its value when the
	 * viewer has been removed.
	 */
	test('keeps the position override when the viewer is removed', async ({
		page,
	}) => {
		const id = wp([
			'post',
			'create',
			'--post_type=product',
			'--post_status=publish',
			'--post_title=E2E Unlink',
			'--porcelain',
		]);

		try {
			wp(['post', 'meta', 'update', id, '_arkid_embed_id', 'e2e-viewer']);
			wp([
				'post',
				'meta',
				'update',
				id,
				'_arkid_embed_url',
				'https://catalogue.arkid.app/e/e2e-viewer',
			]);
			setPosition(id, 'button_only');

			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
			await expect(page.locator(POSITION)).toHaveValue('button_only');

			await page.locator(REMOVE).click();
			await expect(page.locator(REMOVE)).toBeHidden();
			await page.locator('#publish').click();
			await page.waitForURL(/message=1/);

			const meta = JSON.parse(
				wp([
					'post',
					'meta',
					'list',
					id,
					'--keys=_arkid_embed_id,_arkid_embed_position',
					'--fields=meta_key,meta_value',
					'--format=json',
				])
			);
			expect(meta).toEqual([
				{
					meta_key: '_arkid_embed_position',
					meta_value: 'button_only',
				},
			]);
			await expect(page.locator(POSITION)).toHaveValue('button_only');
		} finally {
			wp(['post', 'delete', id, '--force']);
		}
	});

	/**
	 * The three ways a selected viewer can be out of order read differently: a
	 * viewer deleted in ARkid will never sync, an unreachable ARkid will, and a
	 * viewer that was never fetched is only waiting. They used to share one
	 * message that promised the viewer "will appear once the connection
	 * succeeds".
	 */
	test.describe('link state', () => {
		const NOTICE = '.arkid-catalogue-link__link-notice';

		function makeProduct(title, embedId, withSnapshot) {
			const id = wp([
				'post',
				'create',
				'--post_type=product',
				'--post_status=publish',
				`--post_title=${title}`,
				'--porcelain',
			]);
			wp(['post', 'meta', 'update', id, '_arkid_embed_id', embedId]);
			if (withSnapshot) {
				wp([
					'post',
					'meta',
					'update',
					id,
					'_arkid_embed_url',
					'https://catalogue.arkid.app/e/e2e-viewer',
				]);
			}
			return id;
		}

		test('says a deleted viewer no longer exists, and offers the way out', async ({
			page,
		}) => {
			// The stub answers 404 for an id ending in -gone.
			const id = makeProduct('E2E Gone', 'e2e-gone', false);

			try {
				await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

				const notice = page.locator(NOTICE);
				await expect(notice).toBeVisible();
				await expect(notice).toHaveAttribute('data-state', 'missing');
				await expect(notice).toContainText(
					'no longer exists in your ARkid account'
				);
				await expect(notice).not.toContainText('not been synced');
				await expect(page.locator(REMOVE)).toBeVisible();
			} finally {
				wp(['post', 'delete', id, '--force']);
			}
		});

		test('says ARkid could not be asked, and that the product keeps its viewer', async ({
			page,
		}) => {
			// The stub answers 503 for an id ending in -down.
			const id = makeProduct('E2E Down', 'e2e-down', true);

			try {
				await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

				const notice = page.locator(NOTICE);
				await expect(notice).toHaveAttribute('data-state', 'linked');
				await expect(notice).toContainText('could not be checked');
				await expect(notice).not.toContainText('no longer exists');
			} finally {
				wp(['post', 'delete', id, '--force']);
			}
		});

		test('shows no notice for a viewer that is in order', async ({
			page,
		}) => {
			await page.goto(
				`/wp-admin/post.php?post=${fixtures.withViewer}&action=edit`
			);

			await expect(page.locator(REMOVE)).toBeVisible();
			await expect(page.locator(NOTICE)).toHaveCount(0);
		});

		test('hides the notice once another viewer is picked, because it is about the saved one', async ({
			page,
		}) => {
			const id = makeProduct('E2E Replace', 'e2e-gone', false);

			try {
				await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
				await expect(page.locator(NOTICE)).toBeVisible();

				await page
					.locator('#arkid-catalogue-link-metabox .select2-selection')
					.click();
				await page.locator('.select2-results__option').first().click();

				await expect(page.locator(NOTICE)).toBeHidden();
			} finally {
				wp(['post', 'delete', id, '--force']);
			}
		});

		test('hides the notice when the viewer is removed', async ({ page }) => {
			const id = makeProduct('E2E Remove gone', 'e2e-gone', false);

			try {
				await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
				await expect(page.locator(NOTICE)).toBeVisible();

				await page.locator(REMOVE).click();

				await expect(page.locator(NOTICE)).toBeHidden();
			} finally {
				wp(['post', 'delete', id, '--force']);
			}
		});

		test('flags a saved viewer that ARkid does not have', async ({
			page,
		}) => {
			// Saving a product that still selects a viewer ARkid answers 404 for
			// flags it missing and drops what it could have rendered.
			const id = makeProduct('E2E Save gone', 'e2e-gone', true);

			try {
				await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
				await page.locator('#publish').click();
				await page.waitForURL(/message=1/);

				const meta = JSON.parse(
					wp([
						'post',
						'meta',
						'list',
						id,
						'--keys=_arkid_embed_id,_arkid_embed_url,_arkid_embed_status',
						'--fields=meta_key,meta_value',
						'--format=json',
					])
				);
				expect(meta).toEqual(
					expect.arrayContaining([
						{ meta_key: '_arkid_embed_id', meta_value: 'e2e-gone' },
						{
							meta_key: '_arkid_embed_status',
							meta_value: 'missing',
						},
					])
				);
				expect(
					meta.find((row) => row.meta_key === '_arkid_embed_url')
				).toBeUndefined();
				await expect(page.locator(NOTICE)).toHaveAttribute(
					'data-state',
					'missing'
				);
			} finally {
				wp(['post', 'delete', id, '--force']);
			}
		});
	});

	/**
	 * The picker lists the viewers with their thumbnail, number, brand, type and
	 * colours, puts the ones that match the product's name first under a
	 * "Suggested" badge, and has a brand filter.
	 *
	 * The API stub lists three viewers here: `e2e-viewer` ("ARkid E2E Viewer"),
	 * `e2e-viewer-2` ("Acme E2E Viewer 2", type exp) and `e2e-viewer-3` ("ARkid
	 * E2E Viewer 3").
	 */
	test.describe('picker', () => {
		const PICKER = '#arkid-catalogue-link-metabox .select2-selection';
		const OPTIONS = '.select2-results__option';
		let id = '';

		test.beforeEach(async ({ page }) => {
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
			id = wp([
				'post',
				'create',
				'--post_type=product',
				'--post_status=publish',
				'--post_title=ARkid E2E Viewer',
				'--porcelain',
			]);
		});

		test.afterEach(() => {
			wp(['post', 'delete', id, '--force']);
			wp(['option', 'delete', 'arkid_e2e_viewers']);
		});

		test('lists the viewers whose names match the product first, with a Suggested badge, thumbnails and colours', async ({
			page,
		}) => {
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
			await page.locator(PICKER).click();

			const options = page.locator(OPTIONS);
			await expect(options).toHaveCount(3);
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
			await expect(options.nth(2)).toContainText('EXP');
			await expect(
				options.nth(0).getByRole('img', { name: 'Copper Terra: shown' })
			).toBeVisible();
		});

		test('picks a suggested viewer and saves it', async ({ page }) => {
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
			await page.locator(PICKER).click();
			await page
				.locator(OPTIONS)
				.filter({ hasText: 'Acme E2E Viewer 2' })
				.click();

			const preview = page.locator(
				'.arkid-catalogue-link__embed-preview img'
			);
			await expect(preview).toBeVisible();
			await expect(preview).toHaveAttribute(
				'src',
				'https://cloud.arkid.app/covers/e2e-thumb.png'
			);

			await page.locator('#publish').click();
			await page.waitForURL(/message=1/);

			// The saved picture comes back from the server, checked again there.
			await expect(preview).toBeVisible();
			await expect(preview).toHaveAttribute(
				'src',
				'https://cloud.arkid.app/covers/e2e-thumb.png'
			);

			const meta = JSON.parse(
				wp([
					'post',
					'meta',
					'list',
					id,
					'--keys=_arkid_embed_id',
					'--fields=meta_key,meta_value',
					'--format=json',
				])
			);
			expect(meta).toEqual([
				{ meta_key: '_arkid_embed_id', meta_value: 'e2e-viewer-2' },
			]);
		});

		test('filters by brand, without making the filter a field of the product', async ({
			page,
		}) => {
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

			const brand = page.locator('#arkid_catalogue_link_brand');
			await expect(brand).toBeVisible();
			await expect(brand.locator('option')).toHaveText([
				'All brands',
				'Acme',
				'ARkid',
			]);
			await expect(brand).not.toHaveAttribute('name', /.*/);

			await brand.selectOption('Acme');
			await page.locator(PICKER).click();
			const options = page.locator(OPTIONS);
			await expect(options).toHaveCount(1);
			await expect(options.first()).toContainText('Acme E2E Viewer 2');
		});

		test('keeps showing the selected viewer when the filter would hide it', async ({
			page,
		}) => {
			wp(['post', 'meta', 'update', id, '_arkid_embed_id', 'e2e-viewer']);
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

			const selected = page.locator(
				'#arkid-catalogue-link-metabox .select2-selection__rendered'
			);
			await expect(selected).toContainText('#1 - ARkid - E2E Viewer');

			await page
				.locator('#arkid_catalogue_link_brand')
				.selectOption('Acme');
			await page.locator(PICKER).click();
			await expect(page.locator(OPTIONS)).toHaveCount(1);
			await page.keyboard.press('Escape');

			await expect(selected).toContainText('#1 - ARkid - E2E Viewer');
			await expect(
				page.locator('#arkid_catalogue_link_embed_id')
			).toHaveValue('e2e-viewer');
		});

		test('searches across brand and product', async ({ page }) => {
			await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
			await page.locator(PICKER).click();
			await page.keyboard.type('acme viewer');

			await expect(page.locator(OPTIONS)).toHaveCount(1);
			await expect(page.locator(OPTIONS).first()).toContainText('Acme');
		});
	});
});

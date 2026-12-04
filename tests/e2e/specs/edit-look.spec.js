const { test, expect } = require('@playwright/test');
const { viewerSandbox, wp } = require('../helpers');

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
 * The dialog that edits a viewer's look.
 *
 * @param {import('@playwright/test').Page} page
 */
function dialog(page) {
	return page.getByRole('dialog', { name: /^Edit look/ });
}

/**
 * The notice that says what was saved. Found by its class: the words "saved."
 * are also in the sentence under the preview.
 *
 * @param {import('@playwright/test').Locator} box The dialog.
 */
function saved(box) {
	return box.locator('.components-notice.is-success');
}

/**
 * The "Edit look" dialog: opened from the viewers list, the product edit
 * screen and the Products list.
 *
 * The API stub (tests/e2e/mu-plugins/arkid-e2e-api-stub.php) keeps what a PUT
 * sets and lists the PUTs it got in `arkid_e2e_puts`. `e2e-viewer` ("ARkid E2E
 * Viewer") shows "Copper Terra" and hides "Moon Graphite", has `#ffffff` and
 * `#ededed` for its background colours and the environment `env9`; the stub
 * offers `env9` and `env0`.
 *
 * Runs under the block-theme project only: the admin does not vary with the
 * storefront theme (see playwright.config.js).
 */
test.describe('Edit look', () => {
	/** How many times the viewer's frame was asked for. */
	let frameLoads;

	test.beforeEach(async ({ page }) => {
		resetStub();
		frameLoads = 0;
		// A browser must never reach ARkid from a test: not the viewer, not the images.
		await page.route('https://catalogue.arkid.app/**', (route) => {
			if (route.request().resourceType() === 'document') {
				frameLoads += 1;
			}
			return route.fulfill({
				contentType: 'text/html',
				body: '<!doctype html><title>stub</title><p>Stub viewer</p>',
			});
		});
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

	test('opens from the viewers list with the viewer as it is, and its preview beside it', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const open = page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' });
		await open.click();

		const box = dialog(page);
		await expect(box).toBeVisible();
		await expect(
			box.getByRole('heading', { name: 'Edit look: ARkid E2E Viewer' })
		).toBeVisible();
		await expect(
			box.getByRole('checkbox', { name: 'Copper Terra' })
		).toBeChecked();
		await expect(
			box.getByRole('checkbox', { name: 'Moon Graphite' })
		).not.toBeChecked();
		await expect(box.getByLabel('Background colour A')).toHaveValue(
			'#ffffff'
		);
		await expect(box.getByLabel('Background colour B')).toHaveValue(
			'#ededed'
		);
		await expect(box.getByLabel('Environment')).toHaveValue('env9');
		await expect(
			box.getByText(
				'A viewer can be shown on several products. A change applies to all of them.'
			)
		).toBeVisible();
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();

		// The environments come in their groups.
		const groups = box.locator('select optgroup');
		await expect(groups).toHaveCount(2);
		await expect(groups.first()).toHaveAttribute(
			'label',
			'3D Environments'
		);

		// Only the plain address of the viewer, in a sandboxed frame. It is the
		// saved viewer itself, so the sandbox is the one of every other viewer.
		const frame = box.locator('iframe');
		await expect(frame).toHaveAttribute(
			'src',
			'https://catalogue.arkid.app/e/e2e-viewer'
		);
		await expect(frame).toHaveAttribute(
			'title',
			'ARkid E2E Viewer 3D viewer'
		);
		await expect(frame).toHaveAttribute('sandbox', viewerSandbox());
	});

	test('sends only what changed, says so, loads the preview again and updates the dots', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const colors = page
			.locator('#the-list tr')
			.first()
			.locator('.column-colors');
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();

		const box = dialog(page);
		await expect(box.locator('iframe')).toBeVisible();
		await expect.poll(() => frameLoads).toBe(1);

		await box.getByRole('checkbox', { name: 'Moon Graphite' }).check();
		await box.getByLabel('Background colour A').fill('#F00');
		await box.getByLabel('Environment').selectOption('env0');
		await box.getByRole('button', { name: 'Save changes' }).click();

		await expect(saved(box)).toContainText('Saved.');
		expect(puts()).toEqual([
			{
				embed_id: 'e2e-viewer',
				variants: [COPPER, GRAPHITE],
				color_a: '#ff0000',
				environment: 'env0',
			},
		]);
		// What the form shows now is what ARkid kept, and there is nothing to save.
		await expect(box.getByLabel('Background colour A')).toHaveValue(
			'#ff0000'
		);
		await expect(box.getByLabel('Environment')).toHaveValue('env0');
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();
		// The preview was loaded again, so that it shows what was saved.
		await expect.poll(() => frameLoads).toBe(2);

		// Every row of dots for the viewer shows it, behind the dialog (which
		// hides the page from the accessibility tree, so it is found by its markup).
		await expect(
			colors.locator(
				'button[data-name="Moon Graphite"][aria-pressed="true"]'
			)
		).toBeAttached();

		// And it stays: a reload says what ARkid kept.
		await page.reload();
		await expect(
			page
				.locator('#the-list tr')
				.first()
				.locator('.column-colors')
				.getByRole('button', { name: 'Moon Graphite', pressed: true })
		).toBeVisible();
	});

	test('closes with Escape and gives the focus back to the button', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const open = page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' });
		await open.click();
		await expect(dialog(page)).toBeVisible();

		await page.keyboard.press('Escape');

		await expect(dialog(page)).toHaveCount(0);
		await expect(open).toBeFocused();
		// Nothing was sent.
		expect(puts()).toHaveLength(0);
	});

	test('keeps the focus inside while it is open', async ({ page }) => {
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);
		await expect(box.getByLabel('Environment')).toBeVisible();

		// More presses than the dialog has controls, so that the focus goes round.
		for (let i = 0; i < 16; i++) {
			await page.keyboard.press('Tab');
			// Inside the dialog, and never in its frame: tabbing out of a frame
			// leaves the dialog's own handling, and the focus would reach the page
			// behind.
			await expect(box.locator(':focus'), `press ${i + 1}`).toHaveCount(
				1
			);
			await expect(box.locator('iframe:focus')).toHaveCount(0);
		}
	});

	test('says in words that a background colour is wrong and does not send it', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);

		await box.getByLabel('Background colour B').fill('#12');

		await expect(
			box.getByText('Enter a colour as #rrggbb or #rgb.')
		).toBeVisible();
		await expect(box.getByLabel('Background colour B')).toHaveAttribute(
			'aria-invalid',
			'true'
		);
		await box.getByLabel('Environment').selectOption('env0');
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();

		await box.getByLabel('Background colour B').fill('#abc');
		await expect(
			box.getByText('Enter a colour as #rrggbb or #rgb.')
		).toHaveCount(0);
		await box.getByRole('button', { name: 'Save changes' }).click();
		await expect(saved(box)).toContainText('Saved.');
		expect(puts()[0]).toMatchObject({
			color_b: '#aabbcc',
			environment: 'env0',
		});
	});

	test('does not hide the last colour', async ({ page }) => {
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);

		// A click that changes nothing: `uncheck()` would report that.
		await box.getByRole('checkbox', { name: 'Copper Terra' }).click();

		await expect(
			box.getByRole('checkbox', { name: 'Copper Terra' })
		).toBeChecked();
		await expect(
			box.getByText('A viewer has to show at least one colour.')
		).toBeVisible();
	});

	test('shows what ARkid refused, as text, and stays open', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_put', '503']);
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);

		await box.getByLabel('Environment').selectOption('env0');
		await box.getByRole('button', { name: 'Save changes' }).click();

		await expect(box.locator('.components-notice.is-error')).toContainText(
			'ARkid could not be reached'
		);
		await expect(box.getByLabel('Environment')).toHaveValue('env0');
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeEnabled();
	});

	test('a viewer the API key may not change is shown and says that it can still be linked', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_look', '{"can_edit":false}']);
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);

		await expect(
			box.getByText('You can still link it to products.')
		).toBeVisible();
		await expect(box.getByLabel('Environment')).toBeDisabled();
		await expect(box.getByLabel('Background colour A')).toBeDisabled();
		await expect(
			box.getByRole('checkbox', { name: 'Moon Graphite' })
		).toBeDisabled();
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();
	});

	test('fields that the design of the viewer fixes are shown and cannot be changed', async ({
		page,
	}) => {
		wp([
			'option',
			'update',
			'arkid_e2e_look',
			'{"colors_editable":false,"environment_editable":false}',
		]);
		await page.goto(VIEWERS);
		await page
			.locator('#the-list tr')
			.first()
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);

		await expect(box.getByLabel('Background colour A')).toBeDisabled();
		await expect(box.getByLabel('Background colour B')).toBeDisabled();
		await expect(box.getByLabel('Environment')).toBeDisabled();
		await expect(
			box.getByText('Set by the design of the viewer.')
		).toHaveCount(3);

		// The colours to show are not fixed by it.
		await box.getByRole('checkbox', { name: 'Moon Graphite' }).check();
		await box.getByRole('button', { name: 'Save changes' }).click();
		await expect(saved(box)).toContainText('Saved.');
		expect(puts()).toEqual([
			{ embed_id: 'e2e-viewer', variants: [COPPER, GRAPHITE] },
		]);
	});

	test('reads what a click on a dot has not sent yet, before it shows the viewer', async ({
		page,
	}) => {
		await page.goto(VIEWERS);
		const row = page.locator('#the-list tr').first();

		// The pause of the dots is 800 ms; the dialog is asked for at once.
		await row
			.locator('.column-colors')
			.getByRole('button', { name: 'Moon Graphite', pressed: false })
			.click();
		await row
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();

		const box = dialog(page);
		await expect(
			box.getByRole('checkbox', { name: 'Moon Graphite' })
		).toBeChecked();
		expect(puts()).toHaveLength(1);
		await expect(
			box.getByRole('button', { name: 'Save changes' })
		).toBeDisabled();
	});

	test('opens from the Products list, and the dots of its rows change with it', async ({
		page,
	}) => {
		await page.goto(PRODUCTS);
		const rows = page.locator('#the-list tr').filter({
			has: page.getByRole('link', { name: 'E2E Chair', exact: true }),
		});
		const stool = page.locator('#the-list tr').filter({
			has: page.getByRole('link', {
				name: 'E2E Stool (no featured image)',
				exact: true,
			}),
		});

		await rows
			.getByRole('button', { name: 'Edit look of ARkid E2E Viewer' })
			.click();
		const box = dialog(page);
		await box.getByRole('checkbox', { name: 'Moon Graphite' }).check();
		await box.getByRole('button', { name: 'Save changes' }).click();
		await expect(saved(box)).toContainText('Saved.');
		await box
			.locator('.arkid-catalogue-link__look-actions')
			.getByRole('button', { name: 'Close' })
			.click();

		await expect(dialog(page)).toHaveCount(0);
		await expect(
			stool.getByRole('button', { name: 'Moon Graphite', pressed: true })
		).toBeVisible();
		await expect(
			rows.getByRole('button', { name: 'Moon Graphite', pressed: true })
		).toBeVisible();
	});

	test('opens from the product edit screen, and follows the viewer that is picked', async ({
		page,
	}) => {
		wp(['option', 'update', 'arkid_e2e_viewers', '3']);
		await page.goto(
			`/wp-admin/post.php?post=${fixtures.withViewer}&action=edit`
		);
		const box = page.locator('#arkid-catalogue-link-metabox');
		const open = box.getByRole('button', { name: 'Edit look' });
		await expect(open).toBeVisible();

		await open.click();
		await expect(
			dialog(page).getByRole('heading', {
				name: 'Edit look: ARkid E2E Viewer',
			})
		).toBeVisible();
		await page.keyboard.press('Escape');
		await expect(dialog(page)).toHaveCount(0);

		// Another viewer is picked: the button is for that one.
		await box.locator('.select2-selection').click();
		await page
			.locator('.select2-dropdown .select2-search__field')
			.fill('E2E Viewer 3');
		await page
			.locator('.select2-results__option', { hasText: 'E2E Viewer 3' })
			.click();
		await expect(open).toHaveAttribute('data-embed-id', 'e2e-viewer-3');
		await open.click();
		await expect(
			dialog(page).getByRole('heading', {
				name: 'Edit look: ARkid E2E Viewer 3',
			})
		).toBeVisible();
		await page.keyboard.press('Escape');

		// With no viewer there is nothing to edit.
		await box.getByRole('button', { name: 'Remove viewer' }).click();
		await expect(open).toBeHidden();
	});

	test('is not there for someone the site does not let write', async ({
		page,
	}) => {
		const mu = 'wp-content/mu-plugins/arkid-e2e-no-write.php';
		wp([
			'eval',
			`file_put_contents( ABSPATH . '${mu}', '<?php add_filter( "arkid_catalogue_link_write_capability", static fn() => "do_not_allow" );' );`,
		]);
		try {
			await page.goto(VIEWERS);
			await expect(page.locator('#the-list tr').first()).toBeVisible();
			await expect(
				page.getByRole('button', { name: /^Edit look/ })
			).toHaveCount(0);
			await expect(page.locator('script[src*="admin-look"]')).toHaveCount(
				0
			);
		} finally {
			wp(['eval', `unlink( ABSPATH . '${mu}' );`]);
		}
	});

	test('is only loaded on the screens that open it', async ({ page }) => {
		await page.goto(VIEWERS);
		await expect(page.locator('script[src*="admin-look"]')).toHaveCount(1);
		await expect(page.locator('link[href*="admin-look.css"]')).toHaveCount(
			1
		);

		// The Overview has the "Add viewer" button, which opens the dialog that
		// creates a viewer: the same script, mounted only when it is pressed.
		await page.goto('/wp-admin/admin.php?page=arkid-overview');
		await expect(
			page.locator('script[src*="arkid-catalogue-link/build/index.js"]')
		).toHaveCount(1);
		await expect(page.locator('script[src*="admin-look"]')).toHaveCount(1);
		await expect(page.locator('.components-modal__frame')).toHaveCount(0);

		// The settings of the plugin have no such button.
		await page.goto(
			'/wp-admin/admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link'
		);
		await expect(
			page.locator('script[src*="arkid-catalogue-link/build/index.js"]')
		).toHaveCount(1);
		await expect(page.locator('script[src*="admin-look"]')).toHaveCount(0);

		await page.goto('/wp-admin/index.php');
		await expect(page.locator('script[src*="admin-look"]')).toHaveCount(0);
		await expect(page.locator('link[href*="admin-look.css"]')).toHaveCount(
			0
		);
	});
});

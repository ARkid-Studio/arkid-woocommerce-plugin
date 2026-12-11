const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const {
	activateTheme,
	clearPosition,
	permalink,
	setPosition,
	wp,
} = require('../helpers');

const fixtures = JSON.parse(
	fs.readFileSync(path.join(__dirname, '../.auth/fixtures.json'), 'utf8')
);

const SETTINGS = 'woocommerce_arkid-catalogue-link_settings';
const BLOCK = 'arkid-catalogue-link/product-viewer';
const VIEWERS = 'iframe.arkid-catalogue-link__viewer';

/**
 * The ARkid product viewer: the block and the `[arkid_viewer]` shortcode place the
 * viewer of the product on display anywhere, and the five positions stand down
 * for it.
 *
 * The product page is built by different machinery in the two theme families, so
 * the front-end tests run in both (playwright.config.js). What is only a block
 * theme's (a block in a template, the Site Editor's placeholder) says so.
 */
test.describe('ARkid product viewer', () => {
	/** Templates and template parts a test made, to remove again. */
	let made = [];

	test.beforeAll(({}, testInfo) => {
		activateTheme(testInfo.project.metadata.theme);
	});

	/**
	 * Set one of the plugin's settings, or, with null, take it out again. The
	 * option is read and written whole: `wp option patch` fails for a key that is
	 * not there yet, which is what a setting a test adds is.
	 */
	function setting(key, value) {
		const change =
			value === null
				? `unset( $o['${key}'] );`
				: `$o['${key}'] = '${value}';`;

		wp([
			'eval',
			`
			$o = get_option( '${SETTINGS}', array() );
			$o = is_array( $o ) ? $o : array();
			${change}
			update_option( '${SETTINGS}', $o );
			`,
		]);
	}

	test.afterEach(() => {
		for (const id of made) {
			wp(['post', 'delete', String(id), '--force']);
		}
		made = [];

		const id = String(fixtures.withViewer);
		wp(['post', 'update', id, '--post_content=', '--post_excerpt=']);
		clearPosition(id);
		for (const key of ['button_style', 'button_text', 'default_position']) {
			setting(key, null);
		}
		// As global-setup left it: the gate is on until a merchant turns it off.
		setting('require_consent', 'no');
	});

	function describeProduct({ content = '', excerpt = '' }) {
		wp([
			'post',
			'update',
			String(fixtures.withViewer),
			`--post_content=${content}`,
			`--post_excerpt=${excerpt}`,
		]);
	}

	/**
	 * Save a block theme's template, as the Site Editor does: a post of the
	 * template's type, named for the template and filed under the theme.
	 */
	function customiseTemplate(slug, type, content) {
		const id = wp([
			'eval',
			`
			$theme = get_stylesheet();
			$id    = wp_insert_post( array(
				'post_type'    => '${type}',
				'post_name'    => '${slug}',
				'post_title'   => '${slug}',
				'post_status'  => 'publish',
				'post_content' => ${JSON.stringify(content).replace(/\$/g, '\\$')},
			) );
			wp_set_post_terms( $id, $theme, 'wp_theme' );
			echo $id;
			`,
		]);
		made.push(id);
		return id;
	}

	/**
	 * The single product template with the markup added to the end of it.
	 */
	function addToSingleProduct(markup) {
		const current = wp([
			'eval',
			`echo get_block_template( get_stylesheet() . '//single-product', 'wp_template' )->content;`,
		]);

		return customiseTemplate(
			'single-product',
			'wp_template',
			`${current}\n${markup}`
		);
	}

	async function visit(page) {
		await page.goto(permalink(fixtures.withViewer));
	}

	test('the shortcode shows the viewer once, and the position stands down', async ({
		page,
	}) => {
		// Below the product is the default: it would be a second viewer.
		setPosition(fixtures.withViewer, 'below_product');
		describeProduct({ content: 'The chair. [arkid_viewer]' });

		await visit(page);

		await expect(page.locator(VIEWERS)).toHaveCount(1);
		await expect(
			page.locator('.arkid-catalogue-link__embed--product-viewer')
		).toHaveCount(1);
		await expect(
			page.locator('.arkid-catalogue-link__embed--below')
		).toHaveCount(0);
		await expect(page.locator(VIEWERS)).toHaveAttribute(
			'src',
			/^https:\/\/catalogue\.arkid\.app\/e\/e2e-viewer\?source=woocommerce$/
		);
	});

	test('the shortcode as a button opens the modal, wherever the script was asked for', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'none');
		describeProduct({
			content: '[arkid_viewer mode="button" label="Look at it"]',
		});

		await visit(page);

		const trigger = page.getByRole('button', { name: 'Look at it' });
		await expect(trigger).toBeVisible();
		await expect(trigger).toHaveAttribute('aria-expanded', 'false');
		await trigger.click();

		const dialog = page.locator('#arkid-catalogue-link__dialog');
		await expect(dialog).toBeVisible();
		await expect(dialog.locator('iframe')).toHaveCount(1);
		await expect(trigger).toHaveAttribute('aria-expanded', 'true');

		await page.keyboard.press('Escape');
		await expect(dialog).toBeHidden();
		await expect(trigger).toBeFocused();
	});

	test('the position None shows nothing by itself', async ({ page }) => {
		setPosition(fixtures.withViewer, 'none');

		await visit(page);

		await expect(page.locator(VIEWERS)).toHaveCount(0);
		await expect(page.locator('.arkid-catalogue-link__embed')).toHaveCount(
			0
		);
		await expect(
			page.locator('.arkid-catalogue-link__trigger')
		).toHaveCount(0);
	});

	test('None as the site default leaves the shortcode as the only viewer', async ({
		page,
	}) => {
		setting('default_position', 'none');
		describeProduct({ content: '[arkid_viewer]' });

		await visit(page);

		await expect(page.locator(VIEWERS)).toHaveCount(1);
	});

	/**
	 * `Require visitor consent` is on and the WP Consent API is not installed, so
	 * nobody has consented: the page must hold no viewer, no button and no dialog,
	 * from the position and from the shortcode alike. It is on when it was saved
	 * on, and on a store that never saved it, because it is on until a merchant
	 * turns it off.
	 */
	async function showsNothingWithoutConsent(page) {
		setPosition(fixtures.withViewer, 'below_product');
		describeProduct({
			content: '[arkid_viewer]',
			excerpt:
				'[arkid_viewer mode="button"] [arkid_viewer mode="scroll"]',
		});

		await visit(page);

		await expect(page.locator(VIEWERS)).toHaveCount(0);
		await expect(page.locator('[data-embed-url]')).toHaveCount(0);
		await expect(page.locator('.arkid-catalogue-link__scroll')).toHaveCount(
			0
		);
		await expect(page.locator('#arkid-catalogue-link__dialog')).toHaveCount(
			0
		);
		// Not even the address of the viewer is in the page.
		expect(await page.content()).not.toContain(
			'catalogue.arkid.app/e/e2e-viewer'
		);
	}

	for (const [saved, value] of [
		['saved on', 'yes'],
		['never saved', null],
	]) {
		test(`shows nothing to a visitor who has not consented (${saved})`, async ({
			page,
		}) => {
			setting('require_consent', value);
			await showsNothingWithoutConsent(page);
		});
	}

	test('a scroll button takes the visitor to the next viewer', async ({
		page,
	}) => {
		// The viewer is the automatic one, below the product. The button is in the
		// description, further down the page, so there is no viewer after it and the
		// button goes back to the first one.
		setPosition(fixtures.withViewer, 'below_product');
		describeProduct({ content: '[arkid_viewer mode="scroll"]' });
		await page.setViewportSize({ width: 1280, height: 500 });

		await visit(page);

		const button = page.locator('.arkid-catalogue-link__scroll');
		await expect(button).toBeVisible();
		const viewer = page.locator(
			'.arkid-catalogue-link__embed--below iframe'
		);
		const inView = () =>
			viewer.evaluate((frame) => {
				const box = frame.getBoundingClientRect();
				return box.top < window.innerHeight && box.bottom > 0;
			});
		expect(await inView()).toBe(false);

		await button.click();

		await expect.poll(inView).toBe(true);
		await expect(viewer).toBeFocused();
	});

	test('a scroll button waits hidden when the page has no viewer to go to', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'none');
		describeProduct({ content: '[arkid_viewer mode="scroll"]' });

		await visit(page);

		await expect(
			page.locator('.arkid-catalogue-link__scroll')
		).toBeHidden();
	});

	/**
	 * WooCommerce's general stylesheet, which a classic theme without a stylesheet
	 * of its own for WooCommerce (Twenty Twenty-One has one) loads on every shop
	 * page, and which restyles every `.button`.
	 */
	async function withShopStyles(page) {
		await page.addStyleTag({
			url: '/wp-content/plugins/woocommerce/assets/css/woocommerce.css',
		});
	}

	/**
	 * A theme styles its buttons with a `display` of its own (WooCommerce's
	 * general stylesheet: `.woocommerce button.button { display: inline-block }`),
	 * which beats the `[hidden]` of the browser, so the button has to say so itself.
	 */
	test('a scroll button in the theme button style waits hidden too', async ({
		page,
	}) => {
		setting('button_style', 'theme');
		setPosition(fixtures.withViewer, 'none');
		describeProduct({ content: '[arkid_viewer mode="scroll"]' });

		await visit(page);
		await withShopStyles(page);

		const button = page.locator('.arkid-catalogue-link__scroll');
		await expect(button).toHaveClass(/wp-element-button/);
		await expect(button).toBeHidden();
	});

	test('the logo and the text of a theme button style button are apart', async ({
		page,
	}) => {
		setting('button_style', 'theme');
		setPosition(fixtures.withViewer, 'button_only');

		await visit(page);
		await withShopStyles(page);

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		await expect(trigger).toBeVisible();
		const gap = await trigger.evaluate((el) => {
			const logo = el
				.querySelector('.arkid-catalogue-link__brand-icon')
				.getBoundingClientRect();
			const text = el
				.querySelector('.arkid-catalogue-link__trigger-label')
				.getBoundingClientRect();
			return text.left - logo.right;
		});
		expect(gap).toBeGreaterThanOrEqual(4);
	});

	test('the button of the theme is the default button of the theme when the settings say so', async ({
		page,
	}) => {
		setting('button_style', 'theme');
		setPosition(fixtures.withViewer, 'button_only');

		await visit(page);

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		await expect(trigger).toBeVisible();
		await expect(trigger).toHaveClass(
			/\bbutton\b.*\balt\b.*\bwp-element-button\b/
		);

		// The theme styles it: a button of the plugin's outline has a transparent
		// background, and the theme's has the colour of its buttons.
		const background = await trigger.evaluate(
			(el) => window.getComputedStyle(el).backgroundColor
		);
		expect(background).not.toBe('rgba(0, 0, 0, 0)');
	});

	test('the outline stays the look of the button until the setting is changed', async ({
		page,
	}) => {
		setPosition(fixtures.withViewer, 'button_only');

		await visit(page);

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		await expect(trigger).toBeVisible();
		await expect(trigger).not.toHaveClass(/wp-element-button/);
	});

	/**
	 * Only a block theme leaves a plain button alone: a classic theme such as
	 * Twenty Twenty-One styles every `button` itself, with rules of high
	 * specificity, and the outline then follows the theme as it always did.
	 */
	test('the outline is a thin line that follows the colour of the text, and its radius is a custom property', async ({
		page,
	}, testInfo) => {
		test.skip(
			testInfo.project.metadata.family !== 'block',
			'A classic theme styles every button itself.'
		);
		setPosition(fixtures.withViewer, 'button_only');

		await visit(page);

		const trigger = page.locator(
			'.arkid-catalogue-link__trigger--standalone'
		);
		const style = (property) =>
			trigger.evaluate(
				(el, name) => window.getComputedStyle(el)[name],
				property
			);
		expect(await style('backgroundColor')).toBe('rgba(0, 0, 0, 0)');
		expect(await style('borderTopWidth')).toBe('1px');
		expect(await style('borderTopLeftRadius')).toBe('4px');

		await page.addStyleTag({
			content: ':root { --arkid-catalogue-link-button-radius: 14px; }',
		});
		expect(await style('borderTopLeftRadius')).toBe('14px');
	});

	test.describe('in a block theme', () => {
		test.beforeEach(({}, testInfo) => {
			test.skip(
				testInfo.project.metadata.family !== 'block',
				'The Site Editor and its templates are a block theme’s.'
			);
		});

		test('the block in the single product template shows the viewer once', async ({
			page,
		}) => {
			// A position fires before and after the block. Whichever, one viewer.
			addToSingleProduct(`<!-- wp:${BLOCK} /-->`);

			for (const position of [
				'above_product',
				'below_product',
				'first_image',
				'button_only',
			]) {
				setPosition(fixtures.withViewer, position);
				await visit(page);

				await expect(page.locator(VIEWERS), position).toHaveCount(1);
				await expect(
					page.locator(
						'.arkid-catalogue-link__embed--product-viewer'
					),
					position
				).toHaveCount(1);
				await expect(
					page.locator('.arkid-catalogue-link__trigger'),
					position
				).toHaveCount(0);
			}
		});

		test('the block in a template part is found as well', async ({
			page,
		}) => {
			const theme = wp(['eval', 'echo get_stylesheet();']);
			customiseTemplate(
				'arkid-e2e-viewer',
				'wp_template_part',
				`<!-- wp:${BLOCK} /-->`
			);
			addToSingleProduct(
				`<!-- wp:template-part {"slug":"arkid-e2e-viewer","theme":"${theme}"} /-->`
			);
			setPosition(fixtures.withViewer, 'above_product');

			await visit(page);

			await expect(page.locator(VIEWERS)).toHaveCount(1);
			await expect(
				page.locator('.arkid-catalogue-link__embed--above')
			).toHaveCount(0);
		});

		test('the block as a button, styled by its own settings, opens the modal', async ({
			page,
		}) => {
			addToSingleProduct(
				`<!-- wp:${BLOCK} ${JSON.stringify({
					mode: 'button',
					buttonText: 'Try it in AR',
					backgroundColor: 'vivid-red',
					style: { border: { radius: '30px' } },
				})} /-->`
			);
			setPosition(fixtures.withViewer, 'button_only');

			await visit(page);

			const trigger = page.getByRole('button', { name: 'Try it in AR' });
			await expect(trigger).toHaveCount(1);
			await expect(trigger).toHaveClass(/has-vivid-red-background-color/);
			await expect(trigger).toHaveCSS('border-top-left-radius', '30px');

			await trigger.click();
			await expect(
				page.locator('#arkid-catalogue-link__dialog')
			).toBeVisible();
			await expect(
				page.locator('#arkid-catalogue-link__dialog iframe')
			).toHaveCount(1);
		});

		test('the block shows nothing without consent', async ({ page }) => {
			setting('require_consent', 'yes');
			addToSingleProduct(
				`<!-- wp:${BLOCK} /--><!-- wp:${BLOCK} {"mode":"button"} /-->`
			);

			await visit(page);

			await expect(page.locator(VIEWERS)).toHaveCount(0);
			await expect(page.locator('[data-embed-url]')).toHaveCount(0);
			await expect(
				page.locator('#arkid-catalogue-link__dialog')
			).toHaveCount(0);
		});

		/**
		 * The editor has no product to show, and must not ask ARkid for a viewer
		 * to draw one: it is a placeholder.
		 */
		test('is a placeholder in the editor that asks ARkid for nothing', async ({
			page,
		}) => {
			const arkid = [];
			page.on('request', (request) => {
				if (new URL(request.url()).hostname.endsWith('arkid.app')) {
					arkid.push(request.url());
				}
			});
			try {
				wp([
					'user',
					'meta',
					'update',
					'admin',
					'wp_persisted_preferences',
					JSON.stringify({
						'core/edit-post': { welcomeGuide: false },
						core: { welcomeGuide: false },
					}),
					'--format=json',
				]);
			} catch {
				// The preference's shape varies by version.
			}
			setting('button_text', 'See it at home');

			await page.goto('/wp-admin/post-new.php?post_type=post');
			const modal = page.locator('.components-modal__screen-overlay');
			if (await modal.count()) {
				await page.keyboard.press('Escape');
				await expect(modal).toHaveCount(0);
			}

			await page
				.locator('button[aria-label="Block Inserter"]')
				.first()
				.click();
			await page
				.locator(
					'.block-editor-inserter__search input, input.components-search-control__input'
				)
				.first()
				.fill('ARkid product viewer');
			const results = page.locator(
				'.block-editor-block-types-list__item'
			);
			await expect(results).toHaveCount(1);
			await results.first().click();

			const canvas = page.frameLocator('[name="editor-canvas"]');
			const block = canvas.locator(`[data-type="${BLOCK}"]`);
			await expect(block).toBeVisible();
			await expect(
				block.locator('.components-placeholder')
			).toContainText('ARkid product viewer');
			await expect(block.locator('iframe')).toHaveCount(0);

			// The button modes show the button as the page will, with the text of the settings.
			await page.getByLabel('Show as').selectOption('button');
			await expect(
				block.getByRole('button', { name: 'See it at home' })
			).toBeVisible();
			await page.getByLabel('Button text').fill('Own words');
			await expect(
				block.getByRole('button', { name: 'Own words' })
			).toBeVisible();

			expect(
				arkid,
				'The editor must not load anything from ARkid.'
			).toEqual([]);
		});
	});
});

/* eslint-disable no-console */
const { chromium, request } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { getApiKey, setApiKey, wp } = require('../e2e/helpers');
const config = require('./config');

const SETTINGS_OPTION = 'woocommerce_arkid-catalogue-link_settings';
const ADMIN_USER = process.env.E2E_WP_USER || 'admin';
const ADMIN_PASS = process.env.E2E_WP_PASS || 'password';

async function waitForSite() {
	const api = await request.newContext();
	for (let attempt = 0; attempt < 30; attempt++) {
		try {
			const res = await api.get(`${config.BASE_URL}/wp-json/`);
			if (res.ok()) {
				const body = await res.json();
				if (
					!(body.namespaces || []).includes('arkid-catalogue-link/v1')
				) {
					throw new Error(
						'The arkid-catalogue-link/v1 REST namespace is missing — the plugin is not booting.'
					);
				}
				await api.dispose();
				return;
			}
		} catch (err) {
			if (String(err.message).includes('REST namespace')) {
				throw err;
			}
		}
		await new Promise((resolve) => setTimeout(resolve, 1000));
	}
	await api.dispose();
	throw new Error(`WordPress did not become ready at ${config.BASE_URL}`);
}

function optionOrNull(name) {
	try {
		return wp(['option', 'get', name, '--format=json']);
	} catch {
		return null;
	}
}

/**
 * Remember what the run is about to overwrite, so global-teardown can put it
 * back. CI sites are thrown away, but a developer running this against their
 * dev store should not lose their site title or API key.
 */
function backUp() {
	const backup = {
		blogname: wp(['option', 'get', 'blogname']),
		blogdescription: wp(['option', 'get', 'blogdescription']),
		displayName: wp(['user', 'get', ADMIN_USER, '--field=display_name']),
		theme: wp(['theme', 'list', '--status=active', '--field=name']),
		settings: optionOrNull(SETTINGS_OPTION),
		apiKey: getApiKey(),
	};
	fs.writeFileSync(
		path.join(config.STATE_DIR, 'backup.json'),
		JSON.stringify(backup)
	);
}

function ensureTheme() {
	try {
		wp(['theme', 'get', 'twentytwentyfive', '--field=name']);
	} catch {
		console.log('[assets] installing twentytwentyfive');
		wp(['theme', 'install', 'twentytwentyfive']);
	}
	wp(['theme', 'activate', 'twentytwentyfive']);
}

function installApiStub(payload) {
	const target = path.join(config.WP_PATH, 'wp-content/mu-plugins');
	fs.mkdirSync(target, { recursive: true });
	fs.copyFileSync(
		path.join(__dirname, 'mu-plugins/arkid-assets-api-stub.php'),
		path.join(target, 'arkid-assets-api-stub.php')
	);
	fs.writeFileSync(
		path.join(target, 'arkid-assets-api-stub.json'),
		JSON.stringify(payload)
	);
}

function seedStore() {
	wp(['option', 'update', 'woocommerce_coming_soon', 'no']);
	wp(['option', 'update', 'blogname', config.STORE_NAME]);
	wp(['option', 'update', 'blogdescription', config.STORE_TAGLINE]);
	wp(['user', 'update', ADMIN_USER, '--display_name=Store Manager']);

	// Read-merge-write: the option is only created once a merchant saves the
	// settings screen, so `wp option patch` would fail on a fresh install.
	let settings = {};
	try {
		const raw = JSON.parse(
			wp(['option', 'get', SETTINGS_OPTION, '--format=json'])
		);
		if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
			settings = raw;
		}
	} catch {
		// Absent on a fresh install.
	}
	setApiKey(config.DEMO_API_KEY);
	settings.default_position = 'below_product';
	// The screenshots show the viewer, and the stub site has no WP Consent API to
	// give consent with: the store has turned "Require visitor consent" off.
	settings.require_consent = 'no';
	wp([
		'option',
		'update',
		SETTINGS_OPTION,
		JSON.stringify(settings),
		'--format=json',
	]);
}

/**
 * A demo product with the given title, price and photo.
 *
 * @param {Object}      product
 * @param {string}      product.name
 * @param {string}      product.price
 * @param {string}      product.description
 * @param {string}      product.shortDescription
 * @param {string|null} product.image            The address of the photo, or null for none.
 * @return {string} The new product's id.
 */
function createProduct({ name, price, description, shortDescription, image }) {
	const args = [
		'wc',
		'product',
		'create',
		`--user=${ADMIN_USER}`,
		`--name=${name}`,
		'--type=simple',
		`--regular_price=${price}`,
		`--description=${description}`,
		`--short_description=${shortDescription}`,
		'--porcelain',
	];
	if (image) {
		args.push(`--images=${JSON.stringify([{ src: image }])}`);
	}
	return wp(args);
}

/**
 * The hero's product: the hero viewer's own title and cover image, so the
 * product photo and the 3D viewer agree. No viewer is attached yet — the first
 * screenshot picks it through the real meta box, which is the flow it shows.
 */
function createHeroProduct(hero) {
	return createProduct({
		name: hero.product_name,
		price: config.PRODUCT.price,
		description: config.PRODUCT.description,
		shortDescription: config.PRODUCT.shortDescription,
		image: hero.image,
	});
}

/**
 * The other products of the Products list, bottom row first so that the list,
 * which shows the newest on top, comes out in the order the config gives them.
 * The ones that are `linked` show their viewer, with what linking stores: the
 * viewer's id, address and picture.
 *
 * @param {Array<Object>} viewers The catalogue.
 * @return {Array<string>} The ids of the products, in the order of the config.
 */
function createListProducts(viewers) {
	const byName = (name) =>
		viewers.find((viewer) => viewer.product_name === name);
	const ids = [];
	for (const entry of [...config.LIST_PRODUCTS].reverse()) {
		const viewer = entry.cover ? byName(entry.cover) : null;
		if (entry.cover && !viewer) {
			throw new Error(
				`LIST_PRODUCTS "${entry.name}" has the cover "${entry.cover}", which is not in the catalogue.`
			);
		}
		const id = createProduct({
			name: entry.name,
			price: entry.price,
			description: config.PRODUCT.description,
			shortDescription: config.PRODUCT.shortDescription,
			image: viewer ? viewer.image : null,
		});
		if (entry.linked) {
			wp([
				'post',
				'meta',
				'update',
				id,
				'_arkid_embed_id',
				viewer.embed_id,
			]);
			wp([
				'post',
				'meta',
				'update',
				id,
				'_arkid_embed_url',
				viewer.embed_url,
			]);
			wp([
				'post',
				'meta',
				'update',
				id,
				'_arkid_embed_image',
				viewer.image,
			]);
		}
		ids.unshift(id);
	}
	return ids;
}

/**
 * Put our meta box at the top of the side column. Left where WordPress puts it,
 * below Publish, it sits at the bottom edge of a 1280x800 screenshot — and the
 * picker's dropdown then opens UPWARD, over the box's own heading.
 */
function orderMetaBoxes() {
	const order = {
		side: 'arkid-catalogue-link-metabox,submitdiv,product_catdiv,tagsdiv-product_tag,postimagediv,woocommerce-product-images',
		normal: 'woocommerce-product-data,postexcerpt,postcustom,slugdiv,commentsdiv',
		advanced: '',
	};
	wp([
		'user',
		'meta',
		'update',
		ADMIN_USER,
		'meta-box-order_product',
		JSON.stringify(order),
		'--format=json',
	]);
}

/**
 * Hide the columns of the Products list that the ARkid column does not need
 * company from, as a merchant does under "Screen Options". At 1280 pixels
 * WooCommerce's own columns leave the ARkid one so little room that every word
 * wraps and a row is three times as tall as it has to be.
 */
function hideProductColumns() {
	wp([
		'user',
		'meta',
		'update',
		ADMIN_USER,
		'manageedit-productcolumnshidden',
		JSON.stringify([
			'sku',
			'global_unique_id',
			'product_cat',
			'product_tag',
			'taxonomy-product_brand',
			'featured',
		]),
		'--format=json',
	]);
}

module.exports = async () => {
	fs.mkdirSync(config.STATE_DIR, { recursive: true });
	fs.mkdirSync(config.OUT_DIR, { recursive: true });

	await waitForSite();
	backUp();

	const payload = config.apiPayload();
	const hero = config.heroViewer();

	ensureTheme();
	installApiStub(payload);
	seedStore();
	orderMetaBoxes();
	hideProductColumns();

	// The rows below the hero first, so the hero is the newest and tops the list.
	const listProductIds = createListProducts(payload.embeds);
	const productId = createHeroProduct(hero);
	fs.writeFileSync(
		path.join(config.STATE_DIR, 'fixtures.json'),
		JSON.stringify({ productId, listProductIds, hero }, null, 2)
	);
	console.log(
		`[assets] demo product ${productId} "${hero.product_name}" and ${listProductIds.length} more ready`
	);

	const browser = await chromium.launch({
		executablePath: process.env.CHROMIUM_PATH || undefined,
		args: config.CHROMIUM_ARGS,
	});
	const page = await browser.newPage({ baseURL: config.BASE_URL });
	await page.goto('/wp-login.php');
	await page.fill('#user_login', ADMIN_USER);
	await page.fill('#user_pass', ADMIN_PASS);
	await page.click('#wp-submit');
	await page.waitForURL(/wp-admin/);
	await page
		.context()
		.storageState({ path: path.join(config.STATE_DIR, 'admin.json') });
	await browser.close();
};

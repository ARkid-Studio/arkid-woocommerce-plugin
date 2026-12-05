const { execFileSync } = require('child_process');
const { expect } = require('@playwright/test');

const WP_PATH = process.env.WP_PATH || '/var/www/html';

/**
 * Run wp-cli against the dev install.
 *
 * @param {string[]} args
 * @return {string} trimmed stdout
 */
function wp(args) {
	return execFileSync('wp', [`--path=${WP_PATH}`, ...args], {
		encoding: 'utf8',
	}).trim();
}

/**
 * Where WordPress keeps the API key: the setting of the plugin's connector (see
 * Settings → Connectors). The plugin is skipped while it is written, so that
 * seeding a key does not queue the re-sync that saving one does.
 */
const API_KEY_OPTION = 'arkid_catalogue_link_api_key';
const SKIP_PLUGIN = '--skip-plugins=arkid-catalogue-link';

/**
 * @return {string|null} The API key of the site, or null when there is none.
 */
function getApiKey() {
	try {
		return wp(['option', 'get', API_KEY_OPTION, SKIP_PLUGIN]);
	} catch {
		return null;
	}
}

/**
 * @param {string|null} key The API key to keep, or null to remove it.
 */
function setApiKey(key) {
	if (key === null) {
		try {
			wp(['option', 'delete', API_KEY_OPTION, SKIP_PLUGIN]);
		} catch {
			// There was none.
		}
		return;
	}

	wp(['option', 'update', API_KEY_OPTION, key, SKIP_PLUGIN]);
}

function permalink(postId) {
	return wp(['post', 'url', String(postId)]);
}

/**
 * Drop a per-product override so the site default applies.
 *
 * `wp post meta delete` treats "the key was not there" as an error, which is not
 * a failure for our purposes — the desired state is "no override" either way.
 */
function clearPosition(productId) {
	try {
		wp([
			'post',
			'meta',
			'delete',
			String(productId),
			'_arkid_embed_position',
		]);
	} catch {
		// Already absent.
	}
}

function setPosition(productId, position) {
	wp([
		'post',
		'meta',
		'update',
		String(productId),
		'_arkid_embed_position',
		position,
	]);
}

/**
 * Save the product on its edit screen and wait for the "updated" notice.
 *
 * Wait for the notice, not for `message=1` in the address: as the page loads,
 * WordPress takes that argument out of the address again
 * (`wp_admin_canonical_url()`), so a wait that starts a moment late never sees
 * it.
 *
 * @param {import('@playwright/test').Page} page
 */
async function saveProduct(page) {
	await page.locator('#publish').click();
	await expect(page.locator('#message.updated')).toBeVisible();
}

function activeTheme() {
	return wp(['theme', 'list', '--status=active', '--field=name']);
}

/**
 * Switch themes, skipping the work when we are already on the right one.
 *
 * Theme state is global to the install, which is why playwright.config.js pins
 * workers to 1: two projects switching underneath each other would interleave.
 */
function activateTheme(slug) {
	if (activeTheme() === slug) {
		return;
	}
	wp(['theme', 'activate', slug]);
}

/**
 * Read a key out of the plugin's WooCommerce settings option.
 */
function getSetting(key) {
	try {
		const raw = wp([
			'option',
			'get',
			'woocommerce_arkid-catalogue-link_settings',
			'--format=json',
		]);
		const parsed = JSON.parse(raw);
		return parsed && typeof parsed === 'object' ? parsed[key] : undefined;
	} catch {
		return undefined;
	}
}

/**
 * The sandbox the plugin sets on every frame that shows the viewer, as PHP holds
 * it. A spec compares what a page renders with it; that it is the six tokens of
 * ARkid is pinned by the unit tests.
 *
 * @return {string} The value of the `sandbox` attribute.
 */
function viewerSandbox() {
	return wp([
		'eval',
		'echo Arkid\\CatalogueLink\\Frontend\\IframeFactory::SANDBOX;',
	]);
}

module.exports = {
	API_KEY_OPTION,
	WP_PATH,
	activateTheme,
	clearPosition,
	activeTheme,
	getApiKey,
	getSetting,
	permalink,
	saveProduct,
	setApiKey,
	setPosition,
	viewerSandbox,
	wp,
};

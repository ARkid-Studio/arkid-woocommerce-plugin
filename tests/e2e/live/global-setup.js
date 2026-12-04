/* eslint-disable no-console */
const { chromium, request } = require('@playwright/test');
const { execFileSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { getApiKey, setApiKey } = require('../helpers');

const BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8888';
const WP_PATH = process.env.WP_PATH || '/var/www/html';
const USER = process.env.E2E_WP_USER || 'admin';
const PASS = process.env.E2E_WP_PASS || 'password';
const AUTH_DIR = path.join(__dirname, '..', '.auth');
const SETTINGS_OPTION = 'woocommerce_arkid-catalogue-link_settings';
const MU_PLUGINS = path.join(WP_PATH, 'wp-content/mu-plugins');

// SHA-256 of ARkid's public fixture test key, the only key these specs may
// write with: ARkid answers it from fixtures and stores nothing. Any other key
// belongs to an account, and a spec that creates and changes viewers would
// change it.
const TEST_KEY_SHA256 =
	'7c17b6a26f4639618d80b900d819f47fa484a7930761efe1c685fb751d29f866';

function wp(args) {
	return execFileSync('wp', [`--path=${WP_PATH}`, ...args], {
		encoding: 'utf8',
	}).trim();
}

/**
 * The key to write with, from ARKID_API_KEY, or a refusal.
 *
 * @return {string} The public fixture test key.
 */
function testKey() {
	const key = (process.env.ARKID_API_KEY || '').trim();
	if (!key || key.startsWith('encrypted:')) {
		throw new Error(
			"Set ARKID_API_KEY to ARkid's public fixture test key to run the live specs."
		);
	}
	const hash = crypto.createHash('sha256').update(key).digest('hex');
	if (hash !== TEST_KEY_SHA256) {
		throw new Error(
			"ARKID_API_KEY is not ARkid's public fixture test key. The live specs create and change viewers, so they run with that key only."
		);
	}
	return key;
}

/**
 * Read-merge-write of the settings option, which does not exist on a fresh site.
 *
 * @param {Object} values The settings to set.
 */
function seedSettings(values) {
	let settings = {};
	try {
		const raw = JSON.parse(
			wp(['option', 'get', SETTINGS_OPTION, '--format=json'])
		);
		if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
			settings = raw;
		}
	} catch {
		// No option yet: start from an empty object.
	}
	wp([
		'option',
		'update',
		SETTINGS_OPTION,
		JSON.stringify({ ...settings, ...values }),
		'--format=json',
	]);
}

async function waitForSite() {
	const api = await request.newContext();
	for (let attempt = 0; attempt < 30; attempt++) {
		try {
			const res = await api.get(`${BASE_URL}/wp-json/`);
			if (res.ok()) {
				const body = await res.json();
				if (
					(body.namespaces || []).includes('arkid-catalogue-link/v1')
				) {
					await api.dispose();
					return;
				}
			}
		} catch {
			// Not up yet.
		}
		await new Promise((resolve) => setTimeout(resolve, 1000));
	}
	await api.dispose();
	throw new Error(
		`WordPress did not become ready at ${BASE_URL}, or the plugin does not boot there.`
	);
}

/**
 * Specs that talk to ARkid are worthless with a stub in the way, and say so
 * only by passing.
 */
function assertNoStub() {
	const stub = path.join(MU_PLUGINS, 'arkid-e2e-api-stub.php');
	if (fs.existsSync(stub)) {
		throw new Error(
			`${stub} answers for ARkid. A run of the main suite was killed before its teardown: remove the file.`
		);
	}
}

module.exports = async () => {
	const key = testKey();
	fs.mkdirSync(AUTH_DIR, { recursive: true });

	assertNoStub();
	await waitForSite();

	let previous = null;
	try {
		previous = wp(['option', 'get', SETTINGS_OPTION, '--format=json']);
	} catch {
		// No option yet: the teardown deletes it.
	}
	fs.writeFileSync(
		path.join(AUTH_DIR, 'live-settings-backup.json'),
		JSON.stringify({ previous, previousKey: getApiKey() })
	);
	setApiKey(key);
	seedSettings({ fill_embedder_url: 'yes' });

	fs.mkdirSync(MU_PLUGINS, { recursive: true });
	fs.copyFileSync(
		path.join(__dirname, 'mu-plugins/arkid-live-recorder.php'),
		path.join(MU_PLUGINS, 'arkid-live-recorder.php')
	);
	wp(['option', 'update', 'woocommerce_coming_soon', 'no']);
	wp(['option', 'delete', 'arkid_live_log']);

	const browser = await chromium.launch();
	const page = await browser.newPage({ baseURL: BASE_URL });
	await page.goto('/wp-login.php');
	await page.fill('#user_login', USER);
	await page.fill('#user_pass', PASS);
	await page.click('#wp-submit');
	await page.waitForURL(/wp-admin/);
	await page
		.context()
		.storageState({ path: path.join(AUTH_DIR, 'live-admin.json') });
	await browser.close();
	console.log('[live setup] the API key is the fixture test key');
};

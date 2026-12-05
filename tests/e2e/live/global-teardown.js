/* eslint-disable no-console */
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { setApiKey } = require('../helpers');

const WP_PATH = process.env.WP_PATH || '/var/www/html';
const SETTINGS_OPTION = 'woocommerce_arkid-catalogue-link_settings';
const AUTH_DIR = path.join(__dirname, '..', '.auth');

function wp(args) {
	return execFileSync('wp', [`--path=${WP_PATH}`, ...args], {
		encoding: 'utf8',
	}).trim();
}

/**
 * Put back what the run changed: the recorder, the queued work, the settings
 * (the key above all) and the record itself.
 */
module.exports = async () => {
	const recorder = path.join(
		WP_PATH,
		'wp-content/mu-plugins/arkid-live-recorder.php'
	);
	if (fs.existsSync(recorder)) {
		fs.unlinkSync(recorder);
		console.log(`[live teardown] removed ${recorder}`);
	}

	try {
		wp([
			'eval',
			`as_unschedule_all_actions( 'arkid_catalogue_link_fill_embedder_url' ); as_unschedule_all_actions( 'arkid_catalogue_link_refresh_product' ); delete_option( 'arkid_live_log' );`,
		]);
	} catch {
		// Nothing queued, or Action Scheduler is not there.
	}

	const backup = path.join(AUTH_DIR, 'live-settings-backup.json');
	if (!fs.existsSync(backup)) {
		return;
	}
	const { previous, previousKey } = JSON.parse(
		fs.readFileSync(backup, 'utf8')
	);
	if (previousKey !== undefined) {
		setApiKey(previousKey);
	}
	if (previous === null) {
		try {
			wp(['option', 'delete', SETTINGS_OPTION]);
		} catch {
			// Already gone.
		}
	} else {
		wp(['option', 'update', SETTINGS_OPTION, previous, '--format=json']);
	}
	fs.unlinkSync(backup);
	console.log('[live teardown] restored the settings that preceded the run');
};

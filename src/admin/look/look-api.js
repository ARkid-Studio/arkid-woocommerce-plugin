/**
 * ARkid Catalogue Link — the requests of the look dialog.
 *
 * Through `wp.apiFetch`, which WordPress has already pointed at this site's REST
 * API with the user's nonce. It renews the nonce of a page that was left open and
 * asks for the names in the user's language (`_locale=user`), which is what the
 * environments need. The dialog is the one place that reads these routes with it;
 * the colour dots, which must work as the page is left, post with `fetch`
 * (`../rest.js`).
 */

/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

const BASE = 'arkid-catalogue-link/v1';

function embedPath(embedId) {
	return `${BASE}/embeds/${encodeURIComponent(embedId)}`;
}

/**
 * The viewer, as ARkid has it now.
 *
 * @param {string} embedId The viewer.
 * @return {Promise<Object>} The viewer.
 */
export function getViewer(embedId) {
	return apiFetch({ path: embedPath(embedId) });
}

/**
 * The environments a viewer can be set to, named in the user's language.
 *
 * @return {Promise<Array>} Each as `{environment, name, group}`.
 */
export function getEnvironments() {
	return apiFetch({ path: `${BASE}/environments` });
}

/**
 * Change a viewer. Posted, because some hosts and firewalls refuse a PUT.
 *
 * @param {string} embedId The viewer.
 * @param {Object} changes The fields to change: `variants`, `color_a`, `color_b`, `environment`.
 * @return {Promise<Object>} The viewer as ARkid saved it.
 */
export function saveViewer(embedId, changes) {
	return apiFetch({
		path: embedPath(embedId),
		method: 'POST',
		data: changes,
	});
}

/**
 * What a refused request says, as text.
 *
 * `apiFetch` rejects with the body of the answer. The `message` and the `errors`
 * are the server's and ARkid's own words: show them as text, never as markup.
 *
 * @param {*} error What the request rejected with.
 * @return {{message: string, errors: Object<string, string>}} The words.
 */
export function describeError(error) {
	const errors = {};
	const raw = error?.data?.errors;
	if (raw && typeof raw === 'object') {
		Object.keys(raw).forEach((field) => {
			if (typeof raw[field] === 'string' && raw[field] !== '') {
				errors[field] = raw[field];
			}
		});
	}

	return {
		message: typeof error?.message === 'string' ? error.message : '',
		errors,
	};
}

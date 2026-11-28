/**
 * ARkid Catalogue Link — the requests of the dialog that creates a viewer.
 *
 * Through `wp.apiFetch`, as the look dialog's (`../look/look-api.js`), which it
 * shares the environments, the read of a viewer and the words of an error with.
 * Linking the new viewer to a product is the Products list's own route
 * (`../link-api.js`), so that a link made here is the same link, with the same
 * answer, as one made from the list.
 */

/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Internal dependencies
 */
export { linkProduct } from '../link-api';
export { describeError, getEnvironments, getViewer } from '../look/look-api';

const BASE = 'arkid-catalogue-link/v1';

/**
 * The products of the catalogue a viewer can be made of.
 *
 * @param {number=} forProduct The shop product to suggest a model for; the models its name matches come first.
 * @return {Promise<{products: Array, suggested_id: string}>} The models, light; `suggested_id` is the closest match or ''.
 */
export function getCatalogue(forProduct) {
	const id = Number.parseInt(forProduct, 10);
	const query = Number.isInteger(id) && id > 0 ? `?for_product=${id}` : '';

	return apiFetch({ path: `${BASE}/catalogue${query}` });
}

/**
 * One product of the catalogue, whole: its colours and the look a new viewer of
 * it starts with.
 *
 * @param {string} productId The model.
 * @return {Promise<Object>} The model.
 */
export function getCatalogueProduct(productId) {
	return apiFetch({
		path: `${BASE}/catalogue/${encodeURIComponent(productId)}`,
	});
}

/**
 * What `apiFetch` rejects with when no answer that can be read came back from
 * the site: the connection dropped or timed out (`fetch_error`), or the answer
 * was a web server's error page and not JSON (`invalid_json`).
 */
const NO_ANSWER = ['fetch_error', 'invalid_json'];

/**
 * Whether a failed request is one whose answer was lost. For the request that
 * creates a viewer it is not "nothing happened": the site may have asked ARkid
 * and ARkid may have saved the viewer.
 *
 * @param {*} error What the request rejected with.
 * @return {boolean} True if the answer never came.
 */
export function isAnswerLost(error) {
	return NO_ANSWER.includes(error?.code);
}

/**
 * Create a viewer. This is the request that can count against the ARkid plan,
 * and it is sent once for each press of the button.
 *
 * @param {Object} body The model and the look: see `buildBody()`.
 * @return {Promise<{embed: Object, label: string}>} The viewer as ARkid made it.
 */
export function createViewer(body) {
	return apiFetch({
		path: `${BASE}/embeds`,
		method: 'POST',
		data: body,
	});
}

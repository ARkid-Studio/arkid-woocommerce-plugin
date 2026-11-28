/**
 * ARkid Catalogue Link — the requests of the Products list's link actions.
 *
 * Linking and unlinking are POSTs to the plugin's REST routes with the REST
 * nonce, as WordPress's own admin scripts send theirs. An undo is a link of what
 * the answer of the first request said was there before.
 */

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

/**
 * Send one request and say how it went.
 *
 * @param {string} path The route below the products route: "12/link".
 * @param {Object} body The JSON body.
 * @return {Promise<{ok: boolean, data?: Object, message?: string}>} The answer, or why there is none.
 */
async function post(path, body) {
	const { productsUrl, nonce } = settings();
	if (!productsUrl || typeof window.fetch !== 'function') {
		return { ok: false, message: '' };
	}

	let response;
	try {
		response = await window.fetch(`${productsUrl}/${path}`, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': nonce,
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
			body: JSON.stringify(body),
		});
	} catch {
		return { ok: false, message: '' };
	}

	let data = null;
	try {
		data = await response.json();
	} catch {
		// Not JSON (a proxy's error page, say): no message to show.
	}

	if (response.ok && data && typeof data === 'object') {
		return { ok: true, data };
	}

	return {
		ok: false,
		message: data && typeof data.message === 'string' ? data.message : '',
	};
}

/**
 * Link a viewer to a product, in place of the one it has.
 *
 * @param {number}  productId The product.
 * @param {string}  embedId   The viewer.
 * @param {string=} position  The position override to store; left out, the product keeps its own.
 * @return {Promise<{ok: boolean, data?: Object, message?: string}>} The answer.
 */
export function linkProduct(productId, embedId, position) {
	const body = { embed_id: embedId };
	if (typeof position === 'string') {
		body.position = position;
	}
	return post(`${productId}/link`, body);
}

/**
 * Take the viewer off a product.
 *
 * @param {number}  productId The product.
 * @param {string=} position  The position override to store; left out, the product keeps its own.
 * @return {Promise<{ok: boolean, data?: Object, message?: string}>} The answer.
 */
export function unlinkProduct(productId, position) {
	const body = {};
	if (typeof position === 'string') {
		body.position = position;
	}
	return post(`${productId}/unlink`, body);
}

/**
 * Put a product back as an answer said it was.
 *
 * @param {number} productId The product.
 * @param {Object} previous  The answer's `previous`: `embed_id` and `position`.
 * @return {Promise<{ok: boolean, data?: Object, message?: string}>} The answer.
 */
export function restoreProduct(productId, previous) {
	const position =
		typeof previous.position === 'string' ? previous.position : undefined;

	return previous.embed_id
		? linkProduct(productId, previous.embed_id, position)
		: unlinkProduct(productId, position);
}

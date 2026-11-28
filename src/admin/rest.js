/**
 * ARkid Catalogue Link — the requests the admin scripts send to the plugin's
 * REST routes.
 *
 * JSON in and out, with the REST nonce that WordPress asks for, as its own admin
 * scripts send theirs. A nonce does not last for ever: a page left open for a
 * day (WordPress counts a nonce valid for between twelve and twenty-four hours)
 * is refused with `rest_cookie_invalid_nonce`. The request is then sent again
 * with a fresh nonce from `admin-ajax.php?action=rest-nonce`, as `wp.apiFetch`
 * does, so a merchant who comes back to an old tab loses nothing.
 */

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

/**
 * A fresh REST nonce, stored where the next request reads it.
 *
 * @return {Promise<boolean>} Whether there is one.
 */
async function refreshNonce() {
	const { nonceUrl } = settings();
	if (!nonceUrl) {
		return false;
	}

	try {
		const response = await window.fetch(nonceUrl, {
			credentials: 'same-origin',
		});
		const nonce = response.ok ? (await response.text()).trim() : '';
		// What WordPress makes: ten hexadecimal characters. Anything else is an
		// error page, which must not become a header.
		if (!/^[0-9a-f]{10}$/i.test(nonce)) {
			return false;
		}
		settings().nonce = nonce;
		return true;
	} catch {
		return false;
	}
}

/**
 * What a failed answer says about each field: its `data.errors`, text only.
 *
 * @param {*} data The decoded body.
 * @return {Object<string, string>} Message by field.
 */
function fieldErrors(data) {
	const errors = {};
	const raw = data?.data?.errors;
	if (raw && typeof raw === 'object') {
		Object.keys(raw).forEach((field) => {
			if (typeof raw[field] === 'string' && raw[field] !== '') {
				errors[field] = raw[field];
			}
		});
	}
	return errors;
}

async function send(url, { method, body, keepalive }) {
	const { nonce } = settings();
	const headers = {
		'X-WP-Nonce': nonce,
		Accept: 'application/json',
	};
	const init = { method, credentials: 'same-origin', headers };
	if (body !== undefined) {
		headers['Content-Type'] = 'application/json';
		init.body = JSON.stringify(body);
	}
	if (keepalive) {
		init.keepalive = true;
	}

	let response;
	try {
		response = await window.fetch(url, init);
	} catch {
		return { ok: false, status: 0, code: '', message: '', errors: {} };
	}

	let data = null;
	try {
		data = await response.json();
	} catch {
		// Not JSON (a proxy's error page, say): there is no message to show.
	}

	if (response.ok && data && typeof data === 'object') {
		return { ok: true, status: response.status, data };
	}

	return {
		ok: false,
		status: response.status,
		code: typeof data?.code === 'string' ? data.code : '',
		message: typeof data?.message === 'string' ? data.message : '',
		errors: fieldErrors(data),
	};
}

/**
 * Send one request to a route of the plugin and say how it went.
 *
 * @param {string}   url               The address of the route.
 * @param {Object}   options
 * @param {string=}  options.method    The verb; GET by default.
 * @param {Object=}  options.body      Sent as JSON; left out, no body is sent.
 * @param {boolean=} options.keepalive Lets the request outlive the page, for a save made as the page is left.
 * @return {Promise<{ok: boolean, status: number, data?: Object, code?: string, message?: string, errors?: Object<string, string>}>} The answer, or why there is none. `message` and `errors` are text from the server, and from ARkid through it: show them as text.
 */
export async function request(
	url,
	{ method = 'GET', body, keepalive = false } = {}
) {
	if (!url || typeof window.fetch !== 'function') {
		return { ok: false, status: 0, code: '', message: '', errors: {} };
	}

	const options = { method, body, keepalive };
	const result = await send(url, options);

	if (
		result.status === 403 &&
		result.code === 'rest_cookie_invalid_nonce' &&
		(await refreshNonce())
	) {
		return send(url, options);
	}

	return result;
}

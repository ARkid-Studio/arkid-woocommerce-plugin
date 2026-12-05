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
 *
 * That renewal comes after a refusal, and a save sent as the page is left cannot
 * wait for one: its renewal is a request of a page that is going. So the nonce is
 * also renewed before it can expire (`keepNonceFresh`).
 */

/**
 * The share of its guaranteed life (`nonceTtl`) a nonce gets before it is
 * renewed. The rest is for the time between the server making it and the script
 * starting, and for a slow answer.
 */
const RENEW_AT = 0.9;

/** The pause, in milliseconds, before a renewal that did not work is tried again. */
const RETRY_AFTER = 30000;

/** When the nonce the scripts hold was made, as far as this page knows. */
let issuedAt = Date.now();
let lastTry = 0;
let renewing = null;

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

async function fetchNonce() {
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
		issuedAt = Date.now();
		return true;
	} catch {
		return false;
	}
}

/**
 * A fresh REST nonce, stored where the next request reads it. Asked for once at a
 * time: whoever comes while it is out waits for the same answer.
 *
 * @return {Promise<boolean>} Whether there is one.
 */
function refreshNonce() {
	if (!renewing) {
		lastTry = Date.now();
		renewing = fetchNonce().finally(() => {
			renewing = null;
		});
	}
	return renewing;
}

/**
 * Renew the nonce before it can expire, when someone next touches the page.
 *
 * Without it the first request after a long absence is refused and then renewed,
 * which is fine for a save that is waiting for its answer and lost for one that
 * is sent as the page is left (`keepalive`): the page is gone before the renewal
 * is answered. A nonce that is older than WordPress is sure to honour (`nonceTtl`
 * seconds: half the `nonce_life` it counts a nonce valid for) is therefore
 * replaced on the first click, key press or return to the tab, which leaves the
 * pause before a colour is saved for the answer.
 *
 * Nothing runs while nobody is there: a tab that is left alone makes no request.
 *
 * @return {Function} Stops it; for tests.
 */
export function keepNonceFresh() {
	issuedAt = Date.now();
	lastTry = 0;

	const renewIfDue = () => {
		const ttl = Number(settings().nonceTtl);
		if (!(ttl > 0) || Date.now() - issuedAt < ttl * 1000 * RENEW_AT) {
			return;
		}
		// Not while one is out, and not at every key press after one failed.
		if (renewing || Date.now() - lastTry < RETRY_AFTER) {
			return;
		}
		refreshNonce();
	};
	const onVisibility = () => {
		if (document.visibilityState === 'visible') {
			renewIfDue();
		}
	};
	const options = { capture: true, passive: true };

	document.addEventListener('click', renewIfDue, options);
	document.addEventListener('keydown', renewIfDue, options);
	document.addEventListener('visibilitychange', onVisibility);

	return () => {
		document.removeEventListener('click', renewIfDue, options);
		document.removeEventListener('keydown', renewIfDue, options);
		document.removeEventListener('visibilitychange', onVisibility);
	};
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

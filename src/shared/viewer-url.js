/**
 * Which addresses may be loaded as an ARkid viewer.
 *
 * Shared by the storefront modal and the admin preview, so that both fail
 * closed in the same way. Neither knows where the list of hosts comes from:
 * PHP's `IframeFactory::allowed_hosts()` is the one source and each script is
 * handed it in its own localised settings.
 *
 * Which pictures may be shown has its own list (`isThumbnailUrl()`).
 */

const PADDING = /^[\t\n\v\r ]+|[\t\n\v\r ]+$/g;

// The host and the port, then the end of the address or where its path, query or
// fragment starts.
const THUMBNAIL_START = /^https:\/\/([A-Za-z0-9.-]+)(?::([0-9]+))?(?:[/?#]|$)/;

/**
 * Whether `url` is an absolute https URL, the only kind that is ever loaded or
 * linked from API data.
 *
 * @param {*} url The value to check.
 * @return {boolean} Whether it is one.
 */
export function isHttpsUrl(url) {
	if (typeof url !== 'string' || !url.startsWith('https://')) {
		return false;
	}

	try {
		return new URL(url).hostname !== '';
	} catch {
		return false;
	}
}

/**
 * Whether `url` may be loaded as a viewer: an absolute https URL on one of the
 * hosts, or on a subdomain of one.
 *
 * The URL comes from a `data-embed-url` attribute, and attributes are page
 * content, not a trusted channel: a `javascript:` URL set as an iframe's `src`
 * would run in the page's origin.
 *
 * Fails closed: with no hosts, nothing is allowed.
 *
 * @param {*}     url   The value to check.
 * @param {Array} hosts Bare, lower-case host names the server allows.
 * @return {boolean} Whether it may be embedded.
 */
export function isAllowedEmbedUrl(url, hosts) {
	const allowedHosts = Array.isArray(hosts) ? hosts : [];

	// Mirror the server, which accepts only a literal `https://` URL.
	if (!isHttpsUrl(url) || !allowedHosts.length) {
		return false;
	}

	const host = new URL(url).hostname.toLowerCase();

	return allowedHosts.some(
		(allowed) =>
			typeof allowed === 'string' &&
			allowed !== '' &&
			(host === allowed || host.endsWith(`.${allowed}`))
	);
}

/**
 * Whether `url` is a picture the admin may show: a literal `https://` address
 * whose host is, exactly, one of `hosts`, in any case, with no user name or
 * password. A subdomain, a port other than 443, a trailing dot, a host that is
 * not ASCII and anything but a bare host before the first `/`, `?` or `#` are
 * refused, because they are what makes an address name one host here and another
 * in a browser.
 *
 * The same rule as PHP's `Url::thumbnail()`, which the server applies to every
 * picture it sends and keeps; `tests/fixtures/urls/thumbnail-vectors.json` holds
 * the two to the same answers. The list is PHP's `Url::THUMBNAIL_HOSTS`, handed
 * to the script as `thumbnailHosts`.
 *
 * Fails closed: with no hosts, nothing is a picture.
 *
 * @param {*}     url   The value to check.
 * @param {Array} hosts Bare, lower-case host names the server allows.
 * @return {boolean} Whether it may be shown.
 */
export function isThumbnailUrl(url, hosts) {
	if (typeof url !== 'string' || !Array.isArray(hosts)) {
		return false;
	}

	// The same white space PHP's `Url::thumbnail()` takes off.
	const found = THUMBNAIL_START.exec(url.replace(PADDING, ''));

	return (
		found !== null &&
		(found[2] === undefined || found[2] === '443') &&
		hosts.includes(found[1].toLowerCase())
	);
}

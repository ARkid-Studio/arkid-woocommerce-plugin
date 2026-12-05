/**
 * The `sandbox` of a frame that shows the viewer.
 *
 * Every frame that shows the real viewer to a person (the inline frame, the
 * storefront dialog, the preview of wp-admin and the preview of "Edit look") gets
 * these six tokens, in this order: the list ARkid sets on its own embed code. The
 * viewer needs them for its links (a new tab), its downloads and its buy button
 * (the page, after a tap). It submits no form, so `allow-forms` is not one.
 *
 * PHP keeps the same list as `IframeFactory::SANDBOX`, and
 * `tests/phpunit/Frontend/ViewerSandboxTest.php` fails when the two differ. This
 * is the only place a script lists the tokens.
 */
export const VIEWER_SANDBOX =
	'allow-same-origin allow-scripts allow-top-navigation-by-user-activation allow-downloads allow-popups allow-popups-to-escape-sandbox';

const TOKENS = VIEWER_SANDBOX.split(' ');

/**
 * The sandbox of a frame whose host asks for `requested`.
 *
 * A host can narrow the sandbox and never widen it: of what it asks for, only the
 * tokens of the six are kept, in their own order. A token outside them is dropped,
 * so a host that asks for nothing else than one gets a frame with no permission at
 * all. No request, or an empty one, is the six.
 *
 * @param {*} requested The host's value, a space-separated list of tokens.
 * @return {string} The value for the frame's `sandbox` attribute.
 */
export function viewerSandbox(requested) {
	if (typeof requested !== 'string' || requested.trim() === '') {
		return VIEWER_SANDBOX;
	}

	const asked = requested.toLowerCase().split(/\s+/);

	return TOKENS.filter((token) => asked.includes(token)).join(' ');
}

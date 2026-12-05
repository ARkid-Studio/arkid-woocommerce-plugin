/**
 * ARkid Catalogue Link — the viewers that were created for a product and not yet
 * linked to it.
 *
 * Creating a viewer and linking it are two requests, and the second can fail (the
 * network, a session that ran out, a product that was moved to the trash). A
 * viewer that was made is real and can count against the ARkid plan, so a retry
 * must link it and not create it again. The dialog writes the id here before it
 * links, and forgets it once the link is confirmed; whoever opens the dialog for
 * the same product next finds it and offers to link it.
 *
 * It is the browser tab's own memory (`sessionStorage`): it is only a way to
 * avoid a duplicate, a viewer that is forgotten is still in the ARkid account
 * and shows in the viewer list as one that is not linked. Where storage is not
 * there (a private window, blocked site data) nothing is remembered and nothing
 * breaks.
 */

const KEY = 'arkid-catalogue-link:created';

/** How long a memory is kept, in milliseconds: a viewer created yesterday is not what the person means today. */
export const MAX_AGE = 24 * 60 * 60 * 1000;

/**
 * Which entry of the memory is a product's. A network of sites in sub-folders
 * shares one origin, and so one `sessionStorage`, and product 12 of one site is
 * not product 12 of another: the site's REST address, which is its own, goes in
 * front. A page that does not print it (a test) has one site.
 *
 * @param {number|string} productId The shop product.
 * @return {string} The key.
 */
function entryKey(productId) {
	const site = window.arkidCatalogueLinkAdmin?.restUrl;

	return typeof site === 'string' && site !== ''
		? `${site}|${productId}`
		: String(productId);
}

function storage() {
	try {
		return window.sessionStorage || null;
	} catch {
		return null;
	}
}

function read(store) {
	try {
		const parsed = JSON.parse(store.getItem(KEY) || '{}');
		return parsed && typeof parsed === 'object' && !Array.isArray(parsed)
			? parsed
			: {};
	} catch {
		return {};
	}
}

function write(store, memory) {
	try {
		if (Object.keys(memory).length) {
			store.setItem(KEY, JSON.stringify(memory));
		} else {
			store.removeItem(KEY);
		}
	} catch {
		// Full or refused: the memory is a convenience.
	}
}

/**
 * Remember that a viewer was created for a product.
 *
 * @param {number|string} productId The shop product.
 * @param {string}        embedId   The viewer that was made.
 * @param {number=}       now       The time, for tests.
 */
export function rememberCreated(productId, embedId, now = Date.now()) {
	const store = storage();
	if (!store || !productId || !embedId) {
		return;
	}

	write(store, {
		...read(store),
		[entryKey(productId)]: { embedId: String(embedId), at: now },
	});
}

/**
 * The viewer that was created for a product and not linked, or ''.
 *
 * @param {number|string} productId The shop product.
 * @param {number=}       now       The time, for tests.
 * @return {string} The viewer's id.
 */
export function recallCreated(productId, now = Date.now()) {
	const store = storage();
	if (!store || !productId) {
		return '';
	}

	const entry = read(store)[entryKey(productId)];
	if (
		!entry ||
		typeof entry.embedId !== 'string' ||
		typeof entry.at !== 'number' ||
		now - entry.at > MAX_AGE
	) {
		return '';
	}

	return entry.embedId;
}

/**
 * Forget what was remembered for a product.
 *
 * @param {number|string} productId The shop product.
 */
export function forgetCreated(productId) {
	const store = storage();
	if (!store || !productId) {
		return;
	}

	const memory = read(store);
	const key = entryKey(productId);
	if (key in memory) {
		delete memory[key];
		write(store, memory);
	}
}

/**
 * Forget a product's viewer once the product has it: the edit screen of a
 * product that was saved with the viewer that was made for it.
 *
 * @param {number|string} productId The shop product.
 * @param {string}        savedId   The viewer the product is linked to now.
 */
export function forgetIfLinked(productId, savedId) {
	if (
		savedId &&
		recallCreated(productId).toLowerCase() === savedId.toLowerCase()
	) {
		forgetCreated(productId);
	}
}

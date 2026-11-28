/**
 * ARkid Catalogue Link — clickable colour dots.
 *
 * A dot that is a button (`.arkid-catalogue-link__dot[data-interactive]`, which
 * `Admin\ColorDots` prints for someone who may change the viewer) shows or hides
 * its colour when it is clicked. The click shows at once and is saved by
 * `ColorSaver`: after a pause in the clicks, one request at a time, taken back
 * with a notice if ARkid refuses it, and sent as the page is left.
 *
 * A viewer is shared. Every row of dots for it on the page (the same viewer on
 * many rows of the Products list, the viewers list, the product edit screen)
 * shows the same state, and so does the dialog that edits its look: it asks for
 * the pending saves to be sent before it reads the viewer (`FLUSH_EVENT`), and
 * says what it saved (`SAVED_EVENT`).
 */

/**
 * Internal dependencies
 */
import { ColorSaver, colorsOf } from './color-saver';
import { buildColorDots, setDotState } from './color-dots';
import { announce, showNotice } from './list-notice';
import { request } from './rest';

export const DOTS_SELECTOR = '.arkid-catalogue-link__dots';
export const DOT_SELECTOR = '.arkid-catalogue-link__dot[data-interactive]';

/** Sent on `document` by whoever is about to read a viewer: its detail's `pending` list takes the promises to wait for. */
export const FLUSH_EVENT = 'arkid-catalogue-link:flush';
/** Sent on `document` once a viewer was saved elsewhere: its detail's `embed` is what the route answered. */
export const SAVED_EVENT = 'arkid-catalogue-link:embed-saved';

/** The savers, by lower-case viewer id. */
const savers = new Map();

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

function strings() {
	return settings().i18n || {};
}

function key(embedId) {
	return String(embedId).toLowerCase();
}

/**
 * Every row of dots that belongs to a viewer.
 *
 * @param {string} embedId The viewer.
 * @return {HTMLElement[]} The rows.
 */
function wrappersOf(embedId) {
	return Array.from(document.querySelectorAll(DOTS_SELECTOR)).filter(
		(wrapper) =>
			wrapper.dataset.embedId !== undefined &&
			key(wrapper.dataset.embedId) === key(embedId)
	);
}

/**
 * The colours of a row of dots, as it shows them.
 *
 * @param {HTMLElement} wrapper The row.
 * @return {Array} Each colour as `{variant_id, name, rgb, enabled}`.
 */
export function readColors(wrapper) {
	return Array.from(wrapper.querySelectorAll('.arkid-catalogue-link__dot'))
		.filter((dot) => dot.dataset.variantId)
		.map((dot) => ({
			variant_id: dot.dataset.variantId,
			name: dot.dataset.name || '',
			rgb: dot.style.getPropertyValue('--arkid-dot') || '',
			enabled: dot.dataset.state !== 'hidden',
		}));
}

/**
 * Show colours in every row of dots of a viewer.
 *
 * The dots are changed where they are, so that the one that was clicked keeps
 * the keyboard's focus. A row that does not have these colours (ARkid's answer
 * lists others) is drawn again.
 *
 * @param {string} embedId The viewer.
 * @param {Array}  colors  Its colours, all of them.
 */
export function render(embedId, colors) {
	const i18n = strings();

	wrappersOf(embedId).forEach((wrapper) => {
		const dots = Array.from(
			wrapper.querySelectorAll('.arkid-catalogue-link__dot')
		);
		const same =
			dots.length === colors.length &&
			dots.every(
				(dot, index) =>
					dot.dataset.variantId === colors[index].variant_id
			);

		if (!same) {
			const interactive = wrapper.hasAttribute('role');
			const fresh = buildColorDots(colors, i18n, {
				embedId: wrapper.dataset.embedId,
				interactive,
			});
			if (fresh) {
				wrapper.replaceChildren(...fresh.childNodes);
			}
			return;
		}

		dots.forEach((dot, index) =>
			setDotState(dot, colors[index].name, colors[index].enabled, i18n)
		);
	});
}

function setBusy(embedId, busy) {
	wrappersOf(embedId).forEach((wrapper) => {
		if (busy) {
			wrapper.setAttribute('aria-busy', 'true');
		} else {
			wrapper.removeAttribute('aria-busy');
		}
		wrapper.classList.toggle('is-saving', busy);
	});
}

/**
 * Send the colours of a viewer to the plugin's route.
 *
 * @param {string}   embedId  The viewer.
 * @param {string[]} variants The ids of the colours to show, in display order.
 * @param {Object}   options
 * @return {Promise<Object>} The answer of `request()`.
 */
function send(embedId, variants, options) {
	const { restUrl } = settings();

	return request(`${restUrl}/${encodeURIComponent(embedId)}`, {
		method: 'POST',
		body: { variants },
		keepalive: options.keepalive,
	});
}

/**
 * What to tell the person about a save that ARkid or the site refused.
 *
 * @param {Object} result The answer of `request()`.
 * @return {string} The text: ours, and what the server said after it.
 */
export function failureMessage(result) {
	const lead =
		strings().colorsSaveFailed ||
		'The colours could not be saved, so they are back as they were.';

	return result?.message ? `${lead} ${result.message}` : lead;
}

function saverFor(embedId, wrapper) {
	const existing = savers.get(key(embedId));
	// A saver that is idle knows only what the page showed when it was made; the
	// row that was clicked shows what the person sees now.
	if (existing && existing.busy) {
		return existing;
	}

	const saver = new ColorSaver({
		embedId,
		colors: readColors(wrapper),
		send,
		onChange: (colors) => render(embedId, colors),
		onBusy: (busy) => setBusy(embedId, busy),
		onSaved: () => announce(strings().colorsSaved || 'Colours saved.'),
		onFailed: (result) =>
			showNotice({ type: 'error', message: failureMessage(result) }),
	});
	savers.set(key(embedId), saver);

	return saver;
}

function onClick(event) {
	const dot = event.target.closest?.(DOT_SELECTOR);
	if (!dot) {
		return;
	}
	const wrapper = dot.closest(DOTS_SELECTOR);
	const embedId = wrapper?.dataset.embedId;
	if (!embedId || !dot.dataset.variantId) {
		return;
	}

	// The dots sit in rows and cells that open things.
	event.preventDefault();
	event.stopPropagation();

	const result = saverFor(embedId, wrapper).toggle(dot.dataset.variantId);
	if (!result.ok && result.reason === 'last') {
		showNotice({
			type: 'error',
			message:
				strings().lastColor ||
				'A viewer has to show at least one colour.',
		});
	}
}

/**
 * Send what is waiting, for every viewer.
 *
 * @param {Object=}  options
 * @param {boolean=} options.keepalive Let the requests outlive the page.
 * @return {Promise<void[]>} Settled when none is waiting or out.
 */
export function flushAll(options) {
	return Promise.all(
		Array.from(savers.values(), (saver) => saver.flush(options))
	);
}

function onFlush(event) {
	const pending = event.detail?.pending;
	if (Array.isArray(pending)) {
		pending.push(flushAll());
	}
}

function onSaved(event) {
	const embed = event.detail?.embed;
	const colors = colorsOf(embed);
	if (!colors || typeof embed.embed_id !== 'string') {
		return;
	}

	const saver = savers.get(key(embed.embed_id));
	if (saver) {
		saver.confirm(colors);
	} else {
		render(embed.embed_id, colors);
	}
}

/** Test seam: forget every viewer. */
export function resetState() {
	savers.forEach((saver) => saver.dispose());
	savers.clear();
}

/**
 * Bind the page: the clicks, the page being left, and the dialog's events.
 *
 * Delegated, because the product edit screen draws its dots again when another
 * viewer is picked.
 */
export function init() {
	if (!document.querySelector(DOTS_SELECTOR) && !settings().canWrite) {
		return;
	}

	document.addEventListener('click', onClick);
	document.addEventListener(FLUSH_EVENT, onFlush);
	document.addEventListener(SAVED_EVENT, onSaved);

	// A tab that is hidden may never come back, and a page that is left is gone:
	// send what is waiting, in requests that outlive it.
	document.addEventListener('visibilitychange', () => {
		if (document.visibilityState === 'hidden') {
			flushAll({ keepalive: true });
		}
	});
	window.addEventListener('pagehide', () => {
		flushAll({ keepalive: true });
	});
}

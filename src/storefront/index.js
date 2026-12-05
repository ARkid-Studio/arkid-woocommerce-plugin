/**
 * ARkid Catalogue Link — storefront interactivity (vanilla JS).
 *
 * - Binds clicks on `.arkid-catalogue-link__trigger` to open the shared
 *   `<dialog>` and lazily mount the iframe.
 * - Closes on Esc, backdrop click, and the close button. Restores focus.
 * - Toggles `aria-expanded` on the trigger.
 * - Scrolls to the next viewer on the page for `.arkid-catalogue-link__scroll`
 *   buttons (the product viewer block's and shortcode's "scroll" mode), which the
 *   server prints `hidden` and this script shows once there is one to go to.
 *
 * Consent: when `arkidCatalogueLinkStorefront.requireConsent` is true, the
 * server already declined to render the embed if consent is missing — the
 * markup simply isn't on the page. This script only attaches behaviour to
 * markup that exists.
 */

/**
 * Internal dependencies
 */
import { viewerSandbox } from '../shared/viewer-sandbox';
import { isAllowedEmbedUrl as isAllowedHostUrl } from '../shared/viewer-url';

/* eslint-disable @typescript-eslint/no-use-before-define -- Function declarations are hoisted; ordering reflects call flow. */
export const DIALOG_ID = 'arkid-catalogue-link__dialog';
export const TRIGGER_SELECTOR = '.arkid-catalogue-link__trigger';
export const SCROLL_SELECTOR = '.arkid-catalogue-link__scroll';
const VIEWER_SELECTOR = 'iframe.arkid-catalogue-link__viewer';

let lastTrigger = null;
let clickHandler = null;

/**
 * Whether `url` may be loaded as a viewer: an absolute https URL on a host the
 * server allows. The list is the one PHP's IframeFactory uses, handed over in
 * `arkidCatalogueLinkStorefront.allowedHosts`; the check itself is shared with
 * the admin preview (see `src/shared/viewer-url.js`).
 *
 * The URL comes from a `data-embed-url` attribute, and attributes are page
 * content, not a trusted channel: WordPress lets users without
 * `unfiltered_html` keep `class` and `data-*` on a button, so a trigger can be
 * planted in a product description. A `javascript:` URL set as an iframe's `src`
 * would then run in the page's origin.
 *
 * Fails closed: with no list from the server, nothing is allowed.
 *
 * @param {*} url The value to check.
 * @return {boolean} Whether it may be embedded.
 */
export function isAllowedEmbedUrl(url) {
	const config = window.arkidCatalogueLinkStorefront;

	return isAllowedHostUrl(
		url,
		config && Array.isArray(config.allowedHosts) ? config.allowedHosts : []
	);
}

/**
 * The modal's accessible name: the iframe title and the dialog heading.
 *
 * Translated on the server and handed over in
 * `arkidCatalogueLinkStorefront.i18n`; English if the strings are missing.
 *
 * @param {string} productName Product the viewer belongs to, possibly empty.
 * @return {string} The title.
 */
export function viewerTitle(productName) {
	const config = window.arkidCatalogueLinkStorefront;
	const i18n = (config && config.i18n) || {};

	if (!productName) {
		return i18n.viewerTitleNoName || '3D viewer';
	}

	const template =
		typeof i18n.viewerTitle === 'string' && i18n.viewerTitle.includes('%s')
			? i18n.viewerTitle
			: '%s — 3D viewer';
	// A function, not a string: in a replacement string `$&` and `$1` are
	// patterns, and product names are free text. (A name containing `$1` once
	// corrupted the block gallery markup.)
	return template.replace('%s', () => productName);
}

/** Test seam: the module keeps focus-restore state between calls. */
export function resetState() {
	lastTrigger = null;
}

/**
 * The viewer a scroll button goes to: the first one after it in the document, or,
 * from the last one on, the first of the page. The viewer in the modal is not one:
 * it does not exist until it is opened, and is on top of the page when it does.
 *
 * @param {Element}                   origin The button.
 * @param {Document|DocumentFragment} root   The page.
 * @return {Element|null} The viewer's iframe, or null when the page has none.
 */
export function nextViewer(origin, root = document) {
	const viewers = Array.from(root.querySelectorAll(VIEWER_SELECTOR)).filter(
		(viewer) => !viewer.closest('dialog')
	);

	return (
		viewers.find(
			(viewer) =>
				// eslint-disable-next-line no-bitwise -- compareDocumentPosition answers in bit flags.
				origin.compareDocumentPosition(viewer) &
				window.Node.DOCUMENT_POSITION_FOLLOWING
		) ||
		viewers[0] ||
		null
	);
}

/**
 * Show the scroll buttons that have a viewer to go to, and keep the others hidden:
 * a button that does nothing is worse than none.
 *
 * @param {Document|DocumentFragment} root The page.
 */
export function revealScrollButtons(root = document) {
	root.querySelectorAll(SCROLL_SELECTOR).forEach((button) => {
		button.hidden = !nextViewer(button, root);
	});
}

/**
 * Scroll to the viewer after a button, and move focus to it, so that a keyboard
 * or screen reader user lands where the page now shows.
 *
 * @param {Element}                   button The scroll button.
 * @param {Document|DocumentFragment} root   The page.
 */
export function scrollToNextViewer(button, root = document) {
	const target = nextViewer(button, root);
	if (!target) {
		return;
	}

	const reduceMotion =
		typeof window.matchMedia === 'function' &&
		window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	target.scrollIntoView({
		behavior: reduceMotion ? 'auto' : 'smooth',
		block: 'center',
	});
	target.focus({ preventScroll: true });
}

export function init() {
	const dialog = document.getElementById(DIALOG_ID);

	revealScrollButtons();

	// One listener, however often this runs: the same click must not open the
	// dialog, or scroll the page, twice.
	if (clickHandler) {
		document.removeEventListener('click', clickHandler);
	}
	clickHandler = (event) => {
		const scroll = event.target.closest(SCROLL_SELECTOR);
		if (scroll) {
			event.preventDefault();
			scrollToNextViewer(scroll);
			return;
		}

		const trigger = event.target.closest(TRIGGER_SELECTOR);
		if (!trigger) {
			return;
		}
		event.preventDefault();
		openDialog(dialog, trigger);
	};
	document.addEventListener('click', clickHandler);

	if (!dialog) {
		return;
	}

	const closeButton = dialog.querySelector(
		'.arkid-catalogue-link__dialog-close'
	);
	if (closeButton) {
		closeButton.addEventListener('click', () => closeDialog(dialog));
	}

	// Backdrop click: close when the click target is the dialog itself
	// (i.e. outside the inner frame).
	dialog.addEventListener('click', (event) => {
		if (event.target === dialog) {
			closeDialog(dialog);
		}
	});

	dialog.addEventListener('cancel', (event) => {
		// Native Esc handler — fall through to our close so we can
		// restore focus.
		event.preventDefault();
		closeDialog(dialog);
	});

	dialog.addEventListener('close', () => {
		emptyHost(dialog);
		if (lastTrigger) {
			lastTrigger.setAttribute('aria-expanded', 'false');
			lastTrigger.focus();
			lastTrigger = null;
		}
	});
}

export function openDialog(dialog, trigger) {
	const url = trigger.getAttribute('data-embed-url') || '';

	// Covers the new-window fallback below as well as the dialog.
	if (!isAllowedEmbedUrl(url)) {
		return;
	}

	if (!dialog) {
		// Defensive: someone hooked a trigger but the dialog was filtered
		// out. Open the embed URL in a new window as a fallback.
		window.open(url, '_blank', 'noopener');
		return;
	}

	const productName =
		trigger.getAttribute('data-product-name') || document.title || '';

	mountIframe(dialog, url, productName);
	setTitle(dialog, productName);

	lastTrigger = trigger;
	trigger.setAttribute('aria-expanded', 'true');

	if (typeof dialog.showModal === 'function') {
		dialog.showModal();
	} else {
		// Old-browser fallback.
		dialog.setAttribute('open', 'open');
	}
}

export function closeDialog(dialog) {
	if (typeof dialog.close === 'function') {
		dialog.close();
	} else {
		dialog.removeAttribute('open');
		emptyHost(dialog);
		if (lastTrigger) {
			lastTrigger.setAttribute('aria-expanded', 'false');
			lastTrigger.focus();
			lastTrigger = null;
		}
	}
}

export function mountIframe(dialog, url, productName) {
	// The sink checks as well as the caller: this is the line that would
	// otherwise hand an attribute's value to the browser.
	if (!isAllowedEmbedUrl(url)) {
		return;
	}
	const host = dialog.querySelector(
		'.arkid-catalogue-link__dialog-iframe-host'
	);
	if (!host) {
		return;
	}
	const iframe = document.createElement('iframe');
	iframe.className = 'arkid-catalogue-link__viewer';
	iframe.src = url;
	iframe.title = viewerTitle(productName);
	iframe.setAttribute('allowfullscreen', '');
	iframe.setAttribute(
		'allow',
		host.dataset.iframeAllow || 'xr-spatial-tracking'
	);
	iframe.setAttribute('sandbox', viewerSandbox(host.dataset.iframeSandbox));
	iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
	iframe.setAttribute('loading', 'lazy');
	host.appendChild(iframe);
}

export function emptyHost(dialog) {
	const host = dialog.querySelector(
		'.arkid-catalogue-link__dialog-iframe-host'
	);
	if (host) {
		host.replaceChildren();
	}
}

export function setTitle(dialog, productName) {
	const titleEl = dialog.querySelector('#arkid-catalogue-link__dialog-title');
	if (titleEl) {
		titleEl.textContent = viewerTitle(productName);
	}
}

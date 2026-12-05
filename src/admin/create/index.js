/**
 * ARkid Catalogue Link — the dialog that creates a viewer, mounted on demand.
 *
 * Part of the look script (`../look/index.js`), which is on the screens that
 * offer "Create new viewer": the viewer list, the Overview, the Products list and
 * the product edit screen. Nothing of the dialog is in the page until a button is
 * pressed: the press mounts it, and closing it takes it away again.
 *
 * The dialog does not know the page it is on. What it makes is announced on
 * `document` (`CREATED_EVENT`, `LINKED_EVENT`), where the product edit screen's
 * picker and the Products list's rows, which are the main admin script's, take
 * it up.
 */

/**
 * External dependencies
 */
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { CREATED_EVENT, CREATE_EVENT, LINKED_EVENT } from '../events';
import { CreateModal } from './CreateModal';

export const TRIGGER_SELECTOR = '.arkid-catalogue-link__create-viewer';

/** What the page does once a viewer was made for it to show; a seam, because a test cannot reload. */
export const page = {
	reload: () => window.location.reload(),
};

/** The dialog that is open, if any. There is one at a time. */
let current = null;

/**
 * Open the dialog.
 *
 * @param {Object}      options
 * @param {number}      options.productId The shop product the viewer is for, 0 for none.
 * @param {string}      options.name      The product's name.
 * @param {string}      options.mode      'none', 'list' or 'metabox'.
 * @param {HTMLElement} options.trigger   Where focus goes back to.
 * @param {string=}     options.after     'reload' reloads the page once a viewer was made, so that the list shows it.
 * @return {boolean} Whether a dialog was opened.
 */
export function openCreate({ productId, name, mode, trigger, after = '' }) {
	if (current) {
		return false;
	}
	current = { trigger };

	const container = document.createElement('div');
	document.body.append(container);
	const root = createRoot(container);
	let created = false;
	trigger?.setAttribute?.('aria-expanded', 'true');

	let closed = false;
	const close = () => {
		// A second ask (Escape and a button in one breath) finds nothing to close.
		if (closed) {
			return;
		}
		closed = true;
		root.unmount();
		container.remove();
		trigger?.setAttribute?.('aria-expanded', 'false');
		current = null;
		if (created && after === 'reload') {
			page.reload();
			return;
		}
		if (trigger?.isConnected) {
			trigger.focus();
		}
	};

	root.render(
		<CreateModal
			product={productId > 0 ? { id: productId, name } : null}
			mode={mode}
			onClose={close}
			onCreated={({ embed, label }) => {
				created = true;
				if (mode === 'metabox') {
					document.dispatchEvent(
						new CustomEvent(CREATED_EVENT, {
							detail: { productId, embed, label },
						})
					);
				}
			}}
			onLinked={(data) =>
				document.dispatchEvent(
					new CustomEvent(LINKED_EVENT, {
						detail: { productId, name, data },
					})
				)
			}
		/>
	);

	return true;
}

/** Test seam: forget the dialog that is open. */
export function resetState() {
	current = null;
}

/**
 * What a button says about the dialog it opens.
 *
 * @param {HTMLElement} trigger The button.
 * @return {Object} The options of `openCreate()`.
 */
function optionsOf(trigger) {
	const productId = Number.parseInt(trigger.dataset.productId, 10);

	return {
		productId: Number.isInteger(productId) && productId > 0 ? productId : 0,
		name: trigger.dataset.productName || '',
		mode: ['list', 'metabox'].includes(trigger.dataset.mode)
			? trigger.dataset.mode
			: 'none',
		trigger,
		after: trigger.dataset.after || '',
	};
}

/**
 * Bind the page. Delegated, because the Products list's dialog and the buttons
 * of the product edit screen are changed by other scripts.
 */
export function init() {
	document.addEventListener('click', (event) => {
		const trigger = event.target.closest?.(TRIGGER_SELECTOR);
		if (!trigger) {
			return;
		}
		event.preventDefault();
		openCreate(optionsOf(trigger));
	});

	// "Create new viewer" in the Products list's dialog: that one is a dialog of
	// the browser's top layer, which hides this one, so it closes first and asks.
	document.addEventListener(CREATE_EVENT, (event) => {
		const { productId, name, trigger } = event.detail || {};
		openCreate({
			productId: Number.parseInt(productId, 10) || 0,
			name: typeof name === 'string' ? name : '',
			mode: 'list',
			trigger,
		});
	});
}

init();

/**
 * ARkid Catalogue Link — the dialogs that edit a viewer's look and create a
 * viewer.
 *
 * A script of its own, on the screens that have an "Edit look" or a "Create new
 * viewer" button for someone who may change viewers, and nowhere else. Nothing of
 * either dialog is in the page until a button is clicked: the click mounts it, and
 * closing it takes it away again. They share this script, and the form of the look
 * with it (`LookForm`), so that a viewer is made with the same controls it is
 * changed with; `../create/` is the second.
 *
 * Before the dialog reads the viewer, the colour dots are asked to send the
 * clicks that are still waiting (`FLUSH_EVENT`), so that it does not show, and
 * then save over, what ARkid has not been told yet. What it saves is announced
 * to the page (`SAVED_EVENT`), where every row of dots for the viewer changes.
 */

/**
 * External dependencies
 */
import { createRoot } from '@wordpress/element';

/**
 * Internal dependencies
 */
import './look.scss';
import '../create';
import { FLUSH_EVENT, SAVED_EVENT } from '../events';
import { LookModal } from './LookModal';

export const TRIGGER_SELECTOR = '.arkid-catalogue-link__edit-look';

/** The dialog that is open, if any. There is one at a time. */
let current = null;

/**
 * Open the dialog for a button.
 *
 * @param {HTMLElement} trigger The button, with the viewer's id and name in its data attributes.
 * @return {Promise<boolean>} Whether a dialog was opened.
 */
export async function openLook(trigger) {
	const embedId = trigger.getAttribute('data-embed-id') || '';
	if (current || !embedId) {
		return false;
	}

	// Set before the wait, so that a second click does not open a second dialog.
	current = { trigger };
	const pending = [];
	document.dispatchEvent(
		new CustomEvent(FLUSH_EVENT, { detail: { pending } })
	);
	// A save that fell through has told the person already; it must neither keep
	// the dialog from opening nor leave `current` set, which would lock the button.
	await Promise.allSettled(pending);

	const container = document.createElement('div');
	document.body.append(container);
	const root = createRoot(container);
	trigger.setAttribute('aria-expanded', 'true');

	const close = () => {
		root.unmount();
		container.remove();
		trigger.setAttribute('aria-expanded', 'false');
		if (trigger.isConnected) {
			trigger.focus();
		}
		current = null;
	};

	root.render(
		<LookModal
			embedId={embedId}
			name={trigger.getAttribute('data-product-name') || ''}
			onClose={close}
			onSaved={(embed) =>
				document.dispatchEvent(
					new CustomEvent(SAVED_EVENT, { detail: { embed } })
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
 * Bind the page. Delegated, because the buttons of the Products list are drawn
 * again when a viewer is linked, and the product edit screen changes its own.
 */
export function init() {
	document.addEventListener('click', (event) => {
		const trigger = event.target.closest?.(TRIGGER_SELECTOR);
		if (!trigger) {
			return;
		}
		event.preventDefault();
		openLook(trigger);
	});
}

init();

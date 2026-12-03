/**
 * ARkid Catalogue Link — link, change and unlink a viewer from the Products list.
 *
 * The row actions of the list are buttons. "Link viewer" and "Change viewer" open
 * one shared `<dialog>` with the viewer picker in it; "Unlink viewer" takes the
 * viewer off at once. Each sends a POST to the plugin's REST routes, puts the
 * product's new ARkid cell in its row, and says what happened in a notice, with
 * an "Undo" that puts back what the answer says was there before.
 *
 * `showModal()` gives the dialog its focus trap and Escape; the rest is what the
 * browser does not do: focus goes back to the button that opened it, a click on
 * the backdrop closes it, and nothing closes it while a request is out.
 *
 * selectWoo appends its dropdown to the body, which a modal dialog (in the
 * browser's top layer) would hide, so the picker's dropdown is kept inside it.
 */

/**
 * Internal dependencies
 */
import { CREATE_EVENT, LINKED_EVENT } from './events';
import { bindBrands, initPicker } from './viewer-picker';
import { linkProduct, restoreProduct, unlinkProduct } from './link-api';
import { fill, showNotice } from './list-notice';

export const DIALOG_ID = 'arkid-catalogue-link-link-dialog';
export const LINK_SELECTOR = '.arkid-catalogue-link__link-action';
export const UNLINK_SELECTOR = '.arkid-catalogue-link__unlink-action';
/** The suggestion of an unlinked product's cell, which opens the dialog of its row's "Link viewer". */
export const CHIP_SELECTOR = '.arkid-catalogue-link__chip-action';

const UNLINK_WRAP_SELECTOR = '.arkid-catalogue-link__unlink-wrap';

function strings() {
	return (window.arkidCatalogueLinkAdmin || {}).i18n || {};
}

/**
 * The row of a product in the list.
 *
 * @param {number|string} productId The product.
 * @return {HTMLElement|null} Its row.
 */
export function rowOf(productId) {
	return document.getElementById(`post-${productId}`);
}

/**
 * Show a product's new state in its row: the ARkid cell the answer carries,
 * what the buttons say, and whether "Unlink viewer" is there.
 *
 * The cell is HTML that the plugin built on the server with every value escaped,
 * as WordPress's own Quick Edit puts a row it got from the server in the list.
 *
 * @param {HTMLElement|null} row  The row.
 * @param {Object}           data The answer of the route.
 */
export function updateRow(row, data) {
	if (!row) {
		return;
	}
	const i18n = strings();

	const link = row.querySelector(LINK_SELECTOR);
	if (link) {
		const title = link.dataset.productTitle || '';
		link.dataset.embedId = data.embed_id || '';
		link.dataset.embedLabel = data.linked
			? data.label || data.embed_id || ''
			: '';
		link.dataset.suggestedId = '';
		link.dataset.suggestedLabel = '';
		link.textContent = data.linked
			? i18n.changeViewer || 'Change viewer'
			: i18n.linkViewer || 'Link viewer';
		link.setAttribute(
			'aria-label',
			fill(
				(data.linked ? i18n.changeTitle : i18n.linkTitle) || '%s',
				title
			)
		);
	}

	const wrap = row.querySelector(UNLINK_WRAP_SELECTOR);
	if (wrap) {
		wrap.hidden = !data.linked;
	}

	const cell = row.querySelector('td.column-arkid');
	if (cell && typeof data.cell === 'string' && data.cell !== '') {
		const template = document.createElement('template');
		template.innerHTML = data.cell;
		cell.replaceChildren(template.content);
	}
}

/**
 * What to tell the person about the state a link was left in.
 *
 * @param {Object} data  The answer of the route.
 * @param {string} title The product's name.
 * @return {{type: string, message: string}} The kind of notice and its text.
 */
export function noticeFor(data, title) {
	const i18n = strings();
	if (!data.linked) {
		return {
			type: 'success',
			message: fill(i18n.unlinked || 'Viewer unlinked from “%s”.', title),
		};
	}
	if (data.state === 'missing') {
		return {
			type: 'warning',
			message: fill(
				i18n.linkedMissing || 'Viewer linked to “%s”.',
				title
			),
		};
	}
	if (data.state === 'not_synced') {
		return {
			type: 'warning',
			message: fill(
				i18n.linkedNotSynced || 'Viewer linked to “%s”.',
				title
			),
		};
	}
	return {
		type: 'success',
		message: fill(i18n.linked || 'Viewer linked to “%s”.', title),
	};
}

/**
 * Whether an answer left something to put back: an unlink of a viewer, or a
 * link that replaced another viewer or none.
 *
 * @param {Object} data The answer of the route.
 * @return {boolean} Whether there is.
 */
export function isUndoable(data) {
	const previous = data.previous;
	if (!previous || typeof previous.embed_id !== 'string') {
		return false;
	}
	if (!data.linked) {
		return previous.embed_id !== '';
	}
	return (
		previous.embed_id.toLowerCase() !==
		String(data.embed_id || '').toLowerCase()
	);
}

/**
 * Put a product back as it was.
 *
 * @param {number} productId The product.
 * @param {string} title     Its name.
 * @param {Object} previous  The `previous` of the answer to undo.
 */
async function undo(productId, title, previous) {
	const i18n = strings();
	const result = await restoreProduct(productId, previous);

	if (!result.ok) {
		showNotice({
			type: 'error',
			message: result.message || i18n.undoFailed || 'Could not undo.',
		});
		return;
	}

	updateRow(rowOf(productId), result.data);
	showNotice({
		type: 'success',
		message: fill(i18n.undone || 'Undone: “%s”.', title),
	});
}

/**
 * Show what a write did, in the row and in a notice.
 *
 * @param {number}   productId The product.
 * @param {string}   title     Its name.
 * @param {Object}   data      The answer of the route.
 * @param {boolean=} created   Whether the viewer was made for the product just now.
 */
function report(productId, title, data, created = false) {
	updateRow(rowOf(productId), data);

	const notice = noticeFor(data, title);
	if (created && notice.type === 'success' && data.linked) {
		notice.message = fill(
			strings().createdLinked || 'Viewer created and linked to “%s”.',
			title
		);
	}
	showNotice({
		...notice,
		onUndo: isUndoable(data)
			? () => undo(productId, title, data.previous)
			: undefined,
	});
}

/**
 * "Unlink viewer": no confirmation, because the notice has an undo.
 *
 * @param {HTMLButtonElement} button The button of the row.
 */
async function unlink(button) {
	if (button.disabled) {
		return;
	}
	const i18n = strings();
	const productId = Number.parseInt(button.dataset.productId, 10);
	const title = button.dataset.productTitle || '';
	const row = rowOf(productId);

	button.disabled = true;
	row?.setAttribute('aria-busy', 'true');
	const result = await unlinkProduct(productId);
	row?.removeAttribute('aria-busy');
	button.disabled = false;

	if (!result.ok) {
		showNotice({
			type: 'error',
			message:
				result.message ||
				i18n.unlinkFailed ||
				'The viewer could not be unlinked.',
		});
		return;
	}

	report(productId, title, result.data);
	// The button that had focus is gone; its neighbour keeps the row's place.
	row?.querySelector(LINK_SELECTOR)?.focus();
}

/**
 * An `<option>` of the picker.
 *
 * @param {string} value The viewer's id, '' for the placeholder.
 * @param {string} text  What it says.
 * @return {HTMLOptionElement} The option.
 */
function option(value, text) {
	const node = document.createElement('option');
	node.value = value;
	node.textContent = text;
	return node;
}

/**
 * The dialog: one instance, reused by every row.
 *
 * @param {HTMLDialogElement} dialog The `<dialog>`.
 */
function bindDialog(dialog) {
	const $ = window.jQuery;
	const form = dialog.querySelector('form');
	const select = dialog.querySelector('.arkid-catalogue-link__embed-picker');
	const confirm = dialog.querySelector('[data-role="confirm"]');
	if (!form || !select || !confirm || !$) {
		return;
	}
	const brandSelect = dialog.querySelector(
		'.arkid-catalogue-link__brand-select'
	);
	const cancel = dialog.querySelector('[data-role="cancel"]');
	const dismiss = dialog.querySelector('[data-role="dismiss"]');
	const create = dialog.querySelector('[data-role="create"]');
	const status = dialog.querySelector('[data-role="status"]');
	const error = dialog.querySelector('[data-role="error"]');
	const title = dialog.querySelector('[data-role="title"]');

	let opener = null;
	let busy = false;
	let picker = null;
	let brandsLoaded = false;

	const current = () => (opener ? opener.dataset.embedId || '' : '');

	/**
	 * "Link viewer" can be pressed once there is a viewer to link that the
	 * product does not have already.
	 */
	function syncConfirm() {
		const value = String($(select).val() || '');
		confirm.disabled = busy || value === '' || value === current();
	}

	function setBusy(on) {
		busy = on;
		// "true", not an empty attribute: ARIA reads an empty aria-busy as false.
		form.setAttribute('aria-busy', String(on));
		cancel.disabled = on;
		dismiss.disabled = on;
		if (create) {
			create.disabled = on;
		}
		status.textContent = on ? strings().saving || 'Saving…' : '';
		syncConfirm();
	}

	function showError(message) {
		error.querySelector('p').textContent = message;
		error.hidden = message === '';
	}

	function close() {
		if (!busy) {
			dialog.close();
		}
	}

	function start(trigger) {
		const i18n = strings();
		const linked = (trigger.dataset.embedId || '') !== '';
		const name = trigger.dataset.productTitle || '';

		opener = trigger;
		title.textContent = fill(
			(linked ? i18n.changeTitle : i18n.linkTitle) || '%s',
			name
		);
		confirm.textContent = linked
			? i18n.changeViewer || 'Change viewer'
			: i18n.linkViewer || 'Link viewer';
		showError('');
		status.textContent = '';
		if (brandSelect) {
			brandSelect.value = '';
		}

		// The viewer to start from: the one the product has, else the one its name matches.
		const startId = linked
			? trigger.dataset.embedId
			: trigger.dataset.suggestedId || '';
		const startLabel = linked
			? trigger.dataset.embedLabel
			: trigger.dataset.suggestedLabel;
		const $select = $(select);
		$select.empty().append(option('', ''));
		if (startId) {
			$select.append(option(startId, startLabel || startId));
		}
		$select.val(startId || '').trigger('change');

		if (typeof dialog.showModal === 'function') {
			dialog.showModal();
		} else {
			dialog.setAttribute('open', 'open');
		}

		// Built once the dialog is shown, when its width can be measured.
		if (!picker) {
			picker = initPicker(select, {
				dropdownParent: dialog,
				brandSelect,
				allowClear: false,
				productId: () => (opener ? opener.dataset.productId : ''),
			});
			$(select).on('change', syncConfirm);
		}
		if (brandSelect && !brandsLoaded) {
			bindBrands(brandSelect).then((shown) => {
				brandsLoaded = shown;
			});
		}

		syncConfirm();
		dialog.querySelector('.select2-selection')?.focus();
	}

	async function submit(event) {
		event.preventDefault();
		const embedId = String($(select).val() || '');
		if (busy || embedId === '' || !opener) {
			return;
		}

		const i18n = strings();
		const trigger = opener;
		const productId = Number.parseInt(trigger.dataset.productId, 10);
		const name = trigger.dataset.productTitle || '';

		showError('');
		setBusy(true);
		const result = await linkProduct(productId, embedId);
		setBusy(false);

		if (!result.ok) {
			showError(
				result.message ||
					i18n.linkFailed ||
					'Could not link the viewer.'
			);
			return;
		}

		dialog.close();
		report(productId, name, result.data);
	}

	/**
	 * "Create new viewer": this dialog goes, and the one that creates takes its
	 * place for the same product. It cannot stay open under it: a dialog that was
	 * shown with `showModal()` is in the top layer, which nothing else is above.
	 */
	function createInstead() {
		if (busy || !opener) {
			return;
		}
		const trigger = opener;
		dialog.close();
		document.dispatchEvent(
			new CustomEvent(CREATE_EVENT, {
				detail: {
					productId: trigger.dataset.productId,
					name: trigger.dataset.productTitle || '',
					trigger,
				},
			})
		);
	}

	form.addEventListener('submit', submit);
	cancel.addEventListener('click', close);
	dismiss.addEventListener('click', close);
	create?.addEventListener('click', createInstead);

	// Escape closes the dialog, but not while a request is out: the answer
	// would arrive for a dialog that is gone.
	dialog.addEventListener('cancel', (event) => {
		if (busy) {
			event.preventDefault();
		}
	});

	// A click on the backdrop lands on the dialog itself, which the form
	// fills. A press that began inside (selecting text) and ended on the
	// backdrop is not one.
	let pressedOnBackdrop = false;
	dialog.addEventListener('pointerdown', (event) => {
		pressedOnBackdrop = event.target === dialog;
	});
	dialog.addEventListener('click', (event) => {
		if (event.target === dialog && pressedOnBackdrop) {
			close();
		}
	});

	dialog.addEventListener('close', () => {
		if (opener && opener.isConnected) {
			opener.focus();
		}
		opener = null;
	});

	document.addEventListener('click', (event) => {
		const button = event.target.closest(LINK_SELECTOR);
		if (button) {
			event.preventDefault();
			start(button);
		}
	});
}

/**
 * Bind the row actions of the page and the dialog.
 */
export function init() {
	const dialog = document.getElementById(DIALOG_ID);
	if (dialog) {
		bindDialog(dialog);
	}

	// A viewer that the dialog that creates one made and linked to a product.
	document.addEventListener(LINKED_EVENT, (event) => {
		const { productId, name, data } = event.detail || {};
		if (data && typeof data === 'object') {
			report(productId, typeof name === 'string' ? name : '', data, true);
		}
	});

	document.addEventListener('click', (event) => {
		const button = event.target.closest(UNLINK_SELECTOR);
		if (button) {
			event.preventDefault();
			unlink(button);
		}
	});

	// The suggestion in the ARkid column says what the row's "Link viewer" would
	// start on, so it opens that: the same dialog, the same request.
	document.addEventListener('click', (event) => {
		const chip = event.target.closest(CHIP_SELECTOR);
		const link = chip?.closest('tr')?.querySelector(LINK_SELECTOR);
		if (link) {
			event.preventDefault();
			link.click();
		}
	});
}

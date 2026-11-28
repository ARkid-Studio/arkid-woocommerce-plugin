/**
 * ARkid Catalogue Link — the notice of the Products list's link actions.
 *
 * An admin notice in the place WordPress puts them (after the page's heading),
 * announced to screen readers with `wp.a11y.speak`, and with an "Undo" button
 * where there is something to put back. One notice at a time: a newer one
 * replaces it.
 */

const NOTICE_CLASS = 'arkid-catalogue-link__list-notice';

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

/**
 * Replace `%s` with a value; a function, not a string, because in a replacement
 * string `$&` is a pattern and product names are free text.
 *
 * @param {string} template The translated text.
 * @param {string} value    What goes in.
 * @return {string} The text.
 */
export function fill(template, value) {
	return String(template).replace('%s', () => value);
}

/**
 * Say something to a screen reader.
 *
 * @param {string} message    What to say.
 * @param {string} politeness 'polite' or 'assertive'.
 */
export function announce(message, politeness = 'polite') {
	const speak = window.wp?.a11y?.speak;
	if (typeof speak === 'function') {
		speak(message, politeness);
	}
}

/**
 * Take the notice off the page.
 */
export function clearNotice() {
	document
		.querySelectorAll(`.${NOTICE_CLASS}`)
		.forEach((node) => node.remove());
}

/**
 * Show a notice.
 *
 * @param {Object}    notice
 * @param {string}    notice.type    'success', 'warning' or 'error'.
 * @param {string}    notice.message The text.
 * @param {Function=} notice.onUndo  Called when "Undo" is pressed; without it there is no button.
 * @return {HTMLElement} The notice.
 */
export function showNotice({ type, message, onUndo }) {
	const i18n = settings().i18n || {};
	clearNotice();

	const notice = document.createElement('div');
	notice.className = `notice notice-${type} is-dismissible ${NOTICE_CLASS}`;

	const text = document.createElement('p');
	text.append(message);
	if (typeof onUndo === 'function') {
		const undo = document.createElement('button');
		undo.type = 'button';
		undo.className = 'button-link arkid-catalogue-link__undo';
		undo.textContent = i18n.undo || 'Undo';
		undo.addEventListener('click', () => {
			undo.disabled = true;
			onUndo(notice);
		});
		text.append(' ', undo);
	}
	notice.append(text);

	const dismiss = document.createElement('button');
	dismiss.type = 'button';
	dismiss.className = 'notice-dismiss';
	const label = document.createElement('span');
	label.className = 'screen-reader-text';
	label.textContent = i18n.dismissNotice || 'Dismiss this notice.';
	dismiss.append(label);
	dismiss.addEventListener('click', () => notice.remove());
	notice.append(dismiss);

	const anchor = document.querySelector('.wrap .wp-header-end');
	if (anchor) {
		anchor.after(notice);
	} else {
		(document.querySelector('.wrap') || document.body).prepend(notice);
	}

	announce(message, type === 'error' ? 'assertive' : 'polite');

	return notice;
}

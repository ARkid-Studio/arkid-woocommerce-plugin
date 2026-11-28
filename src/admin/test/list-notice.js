/**
 * Internal dependencies
 */
import { announce, clearNotice, fill, showNotice } from '../list-notice';

beforeEach(() => {
	document.body.innerHTML =
		'<div class="wrap"><h1>Products</h1><hr class="wp-header-end"><ul class="subsubsub"></ul></div>';
	window.arkidCatalogueLinkAdmin = {
		i18n: { undo: 'Rückgängig', dismissNotice: 'Hinweis schließen.' },
	};
	window.wp = { a11y: { speak: jest.fn() } };
});

afterEach(() => {
	delete window.wp;
	delete window.arkidCatalogueLinkAdmin;
});

describe('fill', () => {
	it('puts the value in', () => {
		expect(fill('Viewer linked to “%s”.', 'Chair')).toBe(
			'Viewer linked to “Chair”.'
		);
	});

	it('does not read a product name as a replacement pattern', () => {
		expect(fill('Viewer for “%s”.', "Sand $& $' $1 Sky")).toBe(
			"Viewer for “Sand $& $' $1 Sky”."
		);
	});
});

describe('announce', () => {
	it('speaks politely by default and assertively when asked', () => {
		announce('Done');
		announce('Failed', 'assertive');

		expect(window.wp.a11y.speak).toHaveBeenNthCalledWith(1, 'Done', 'polite');
		expect(window.wp.a11y.speak).toHaveBeenNthCalledWith(2, 'Failed', 'assertive');
	});

	it('does nothing without wp.a11y', () => {
		delete window.wp;

		expect(() => announce('Done')).not.toThrow();
	});
});

describe('showNotice', () => {
	it('puts a notice after the page heading, where WordPress puts them', () => {
		const notice = showNotice({ type: 'success', message: 'Unlinked.' });

		expect(document.querySelector('.wp-header-end').nextElementSibling).toBe(notice);
		expect(notice.className).toBe(
			'notice notice-success is-dismissible arkid-catalogue-link__list-notice'
		);
		expect(notice.querySelector('p').textContent).toBe('Unlinked.');
	});

	it('announces it, assertively for an error', () => {
		showNotice({ type: 'success', message: 'Fine.' });
		showNotice({ type: 'error', message: 'Broken.' });

		expect(window.wp.a11y.speak).toHaveBeenNthCalledWith(1, 'Fine.', 'polite');
		expect(window.wp.a11y.speak).toHaveBeenNthCalledWith(2, 'Broken.', 'assertive');
	});

	it('shows one notice at a time', () => {
		showNotice({ type: 'success', message: 'First.' });
		showNotice({ type: 'warning', message: 'Second.' });

		const notices = document.querySelectorAll('.arkid-catalogue-link__list-notice');
		expect(notices).toHaveLength(1);
		expect(notices[0].textContent).toContain('Second.');
		expect(notices[0].className).toContain('notice-warning');
	});

	it('writes the message as text', () => {
		showNotice({ type: 'success', message: '<img src=x onerror="window.pwned=1">' });

		expect(document.querySelector('.arkid-catalogue-link__list-notice img')).toBeNull();
		expect(window.pwned).toBeUndefined();
	});

	it('has an Undo that calls back once, and is then disabled', () => {
		const onUndo = jest.fn();
		const notice = showNotice({ type: 'success', message: 'Unlinked.', onUndo });

		const undo = notice.querySelector('.arkid-catalogue-link__undo');
		expect(undo.textContent).toBe('Rückgängig');
		expect(undo.type).toBe('button');
		undo.click();
		undo.click();

		expect(onUndo).toHaveBeenCalledTimes(1);
		expect(undo.disabled).toBe(true);
	});

	it('has no Undo without something to put back', () => {
		const notice = showNotice({ type: 'success', message: 'Linked.' });

		expect(notice.querySelector('.arkid-catalogue-link__undo')).toBeNull();
	});

	it('can be dismissed, with a button that has a name', () => {
		const notice = showNotice({ type: 'success', message: 'Linked.' });

		const dismiss = notice.querySelector('.notice-dismiss');
		expect(dismiss.type).toBe('button');
		expect(dismiss.textContent).toBe('Hinweis schließen.');
		dismiss.click();

		expect(document.querySelector('.arkid-catalogue-link__list-notice')).toBeNull();
	});

	it('goes to the top of the wrap on a page without the heading marker', () => {
		document.body.innerHTML = '<div class="wrap"><h1>Products</h1></div>';

		const notice = showNotice({ type: 'success', message: 'Linked.' });

		expect(document.querySelector('.wrap').firstElementChild).toBe(notice);
	});

	it('clears its notice', () => {
		showNotice({ type: 'success', message: 'Linked.' });

		clearNotice();

		expect(document.querySelector('.arkid-catalogue-link__list-notice')).toBeNull();
	});
});

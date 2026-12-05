/**
 * Internal dependencies
 */
import { LINKED_EVENT } from '../events';
import {
	init,
	isUndoable,
	noticeFor,
	rowOf,
	updateRow,
} from '../link-dialog';

const I18N = {
	linkViewer: 'Link viewer',
	changeViewer: 'Change viewer',
	linkTitle: 'Link viewer to “%s”',
	changeTitle: 'Change viewer of “%s”',
	linked: 'Viewer linked to “%s”.',
	createdLinked: 'Viewer created and linked to “%s”.',
	linkedNotSynced: 'Linked “%s”, not synced.',
	linkedMissing: 'Linked “%s”, missing.',
	unlinked: 'Viewer unlinked from “%s”.',
	undone: 'The change to “%s” was undone.',
	unlinkFailed: 'The viewer could not be unlinked.',
	undoFailed: 'The change could not be undone.',
	undo: 'Undo',
	dismissNotice: 'Dismiss this notice.',
};

function rowHtml({ linked }) {
	return `
		<tr id="post-12">
			<td class="column-name">
				<div class="row-actions">
					<span class="arkid">
						<button type="button" class="button-link arkid-catalogue-link__link-action"
							data-product-id="12" data-product-title="Fame stroller"
							data-embed-id="${linked ? 'old-viewer' : ''}" data-embed-label="${linked ? '#1 Old' : ''}"
							data-suggested-id="${linked ? '' : 'sug'}" data-suggested-label="${linked ? '' : 'Suggested one'}"
							aria-label="${linked ? 'Change viewer of “Fame stroller”' : 'Link viewer to “Fame stroller”'}">${linked ? 'Change viewer' : 'Link viewer'}</button><span class="arkid-catalogue-link__unlink-wrap"${linked ? '' : ' hidden'}> | <button type="button" class="button-link arkid-catalogue-link__unlink-action" data-product-id="12" data-product-title="Fame stroller">Unlink viewer</button></span>
					</span>
				</div>
			</td>
			<td class="column-arkid" data-colname="ARkid"><span>${linked ? 'Old cell' : '–'}</span></td>
		</tr>`;
}

function page(linked) {
	document.body.innerHTML = `<div class="wrap"><h1>Products</h1><hr class="wp-header-end">
		<table><tbody id="the-list">${rowHtml({ linked })}</tbody></table></div>`;
}

function answer(status, body) {
	return {
		ok: status >= 200 && status < 300,
		json: () => Promise.resolve(body),
	};
}

const UNLINKED = {
	product_id: 12,
	linked: false,
	embed_id: '',
	position: 'above_product',
	state: 'none',
	label: '',
	previous: { embed_id: 'old-viewer', position: 'above_product' },
	cell: '<span class="arkid-catalogue-link__none">No viewer</span>',
};

const LINKED = {
	product_id: 12,
	linked: true,
	embed_id: 'new-viewer',
	position: '',
	state: 'linked',
	label: '#7 - ARkid - New',
	previous: { embed_id: '', position: '' },
	cell: '<div class="arkid-catalogue-link__cell">#7 ARkid New <b>Linked</b></div>',
};

async function flush() {
	// Let the promise chain of a click run to its end.
	for (let i = 0; i < 6; i++) {
		await Promise.resolve();
	}
}

beforeAll(() => {
	// `init()` listens on the document, which every test shares.
	document.body.innerHTML = '';
	window.arkidCatalogueLinkAdmin = {
		productsUrl: 'https://shop.test/wp-json/arkid-catalogue-link/v1/products',
		nonce: 'abc123',
		i18n: I18N,
	};
	init();
});

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = {
		productsUrl: 'https://shop.test/wp-json/arkid-catalogue-link/v1/products',
		nonce: 'abc123',
		i18n: I18N,
	};
	window.wp = { a11y: { speak: jest.fn() } };
	window.fetch = jest.fn();
});

afterEach(() => {
	delete window.fetch;
	delete window.wp;
	document.body.innerHTML = '';
});

describe('rowOf', () => {
	it('finds the row of a product by the id WordPress gives it', () => {
		page(true);

		expect(rowOf(12)).toBe(document.getElementById('post-12'));
		expect(rowOf('12')).toBe(document.getElementById('post-12'));
		expect(rowOf(99)).toBeNull();
	});
});

describe('updateRow', () => {
	it('shows a linked product: the cell, the buttons and the unlink action', () => {
		page(false);

		updateRow(rowOf(12), LINKED);

		const link = document.querySelector('.arkid-catalogue-link__link-action');
		expect(link.textContent).toBe('Change viewer');
		expect(link.getAttribute('aria-label')).toBe('Change viewer of “Fame stroller”');
		expect(link.dataset.embedId).toBe('new-viewer');
		expect(link.dataset.embedLabel).toBe('#7 - ARkid - New');
		expect(link.dataset.suggestedId).toBe('');
		expect(document.querySelector('.arkid-catalogue-link__unlink-wrap').hidden).toBe(false);
		expect(document.querySelector('td.column-arkid').textContent).toBe('#7 ARkid New Linked');
		expect(document.querySelector('td.column-arkid').dataset.colname).toBe('ARkid');
	});

	it('shows an unlinked product the other way round', () => {
		page(true);

		updateRow(rowOf(12), UNLINKED);

		const link = document.querySelector('.arkid-catalogue-link__link-action');
		expect(link.textContent).toBe('Link viewer');
		expect(link.getAttribute('aria-label')).toBe('Link viewer to “Fame stroller”');
		expect(link.dataset.embedId).toBe('');
		expect(link.dataset.embedLabel).toBe('');
		expect(document.querySelector('.arkid-catalogue-link__unlink-wrap').hidden).toBe(true);
		expect(document.querySelector('td.column-arkid').textContent).toBe('No viewer');
	});

	it('names the viewer by its id when the answer has no label', () => {
		page(false);

		updateRow(rowOf(12), { ...LINKED, label: '' });

		expect(document.querySelector('.arkid-catalogue-link__link-action').dataset.embedLabel).toBe(
			'new-viewer'
		);
	});

	it('keeps the cell when the answer has none', () => {
		page(true);

		updateRow(rowOf(12), { ...UNLINKED, cell: '' });

		expect(document.querySelector('td.column-arkid').textContent).toBe('Old cell');
	});

	it('does nothing for a row that is not on the page', () => {
		expect(() => updateRow(null, LINKED)).not.toThrow();
	});
});

describe('noticeFor', () => {
	it('says what happened to a product, by the state its link was left in', () => {
		expect(noticeFor(LINKED, 'Chair')).toEqual({
			type: 'success',
			message: 'Viewer linked to “Chair”.',
		});
		expect(noticeFor({ ...LINKED, state: 'not_synced' }, 'Chair')).toEqual({
			type: 'warning',
			message: 'Linked “Chair”, not synced.',
		});
		expect(noticeFor({ ...LINKED, state: 'missing' }, 'Chair')).toEqual({
			type: 'warning',
			message: 'Linked “Chair”, missing.',
		});
		expect(noticeFor(UNLINKED, 'Chair')).toEqual({
			type: 'success',
			message: 'Viewer unlinked from “Chair”.',
		});
	});

	it('keeps a name with a dollar sign as it is', () => {
		expect(noticeFor(LINKED, 'A $& B').message).toBe('Viewer linked to “A $& B”.');
	});
});

describe('isUndoable', () => {
	it('is for an unlink of a viewer, and for a link that replaced something else', () => {
		expect(isUndoable(UNLINKED)).toBe(true);
		expect(isUndoable({ ...LINKED, previous: { embed_id: 'old', position: '' } })).toBe(true);
		expect(isUndoable(LINKED)).toBe(true); // a first link: undo unlinks it.
	});

	it('is not for an unlink of nothing, or a link of the same viewer', () => {
		expect(isUndoable({ ...UNLINKED, previous: { embed_id: '', position: '' } })).toBe(false);
		expect(isUndoable({ ...LINKED, previous: { embed_id: 'NEW-viewer', position: '' } })).toBe(
			false
		);
	});

	it('is not for an answer without a before', () => {
		expect(isUndoable({ linked: true, embed_id: 'a' })).toBe(false);
		expect(isUndoable({ linked: true, embed_id: 'a', previous: {} })).toBe(false);
	});
});

describe('"Unlink viewer"', () => {
	function unlinkButton() {
		return document.querySelector('.arkid-catalogue-link__unlink-action');
	}

	it('POSTs, shows the change in the row and offers an undo', async () => {
		page(true);
		window.fetch.mockResolvedValue(answer(200, UNLINKED));

		unlinkButton().click();
		expect(unlinkButton().disabled).toBe(true);
		expect(rowOf(12).getAttribute('aria-busy')).toBe('true');
		await flush();

		const [url, request] = window.fetch.mock.calls[0];
		expect(url).toMatch(/\/products\/12\/unlink$/);
		expect(request.method).toBe('POST');
		expect(request.headers['X-WP-Nonce']).toBe('abc123');

		expect(rowOf(12).hasAttribute('aria-busy')).toBe(false);
		expect(document.querySelector('td.column-arkid').textContent).toBe('No viewer');
		expect(document.querySelector('.arkid-catalogue-link__unlink-wrap').hidden).toBe(true);
		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.textContent).toContain('Viewer unlinked from “Fame stroller”.');
		expect(notice.querySelector('.arkid-catalogue-link__undo')).not.toBeNull();
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			'Viewer unlinked from “Fame stroller”.',
			'polite'
		);
		// Focus leaves the button that is gone for the one that stays.
		expect(rowOf(12).ownerDocument.activeElement).toBe(
			document.querySelector('.arkid-catalogue-link__link-action')
		);
	});

	it('undoes: links what the answer said was there, and says so', async () => {
		page(true);
		window.fetch.mockResolvedValueOnce(answer(200, UNLINKED));
		unlinkButton().click();
		await flush();

		window.fetch.mockResolvedValueOnce(
			answer(200, {
				...LINKED,
				embed_id: 'old-viewer',
				label: '#1 Old',
				previous: { embed_id: '', position: 'above_product' },
			})
		);
		document.querySelector('.arkid-catalogue-link__undo').click();
		await flush();

		const [url, request] = window.fetch.mock.calls[1];
		expect(url).toMatch(/\/products\/12\/link$/);
		expect(JSON.parse(request.body)).toEqual({
			embed_id: 'old-viewer',
			position: 'above_product',
		});
		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.textContent).toContain('The change to “Fame stroller” was undone.');
		expect(notice.querySelector('.arkid-catalogue-link__undo')).toBeNull();
		expect(document.querySelector('.arkid-catalogue-link__link-action').textContent).toBe(
			'Change viewer'
		);
		expect(document.querySelector('.arkid-catalogue-link__unlink-wrap').hidden).toBe(false);
	});

	it('says so when the request fails, and leaves the row alone', async () => {
		page(true);
		window.fetch.mockRejectedValue(new TypeError('offline'));

		unlinkButton().click();
		await flush();

		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.className).toContain('notice-error');
		expect(notice.textContent).toContain('The viewer could not be unlinked.');
		expect(document.querySelector('td.column-arkid').textContent).toBe('Old cell');
		expect(unlinkButton().disabled).toBe(false);
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(expect.any(String), 'assertive');
	});

	it('shows the message of a refusal', async () => {
		page(true);
		window.fetch.mockResolvedValue(answer(403, { message: 'Not for you.' }));

		unlinkButton().click();
		await flush();

		expect(document.querySelector('.arkid-catalogue-link__list-notice').textContent).toContain(
			'Not for you.'
		);
	});

	it('says an undo that fails has failed, and keeps the row as it is', async () => {
		page(true);
		window.fetch.mockResolvedValueOnce(answer(200, UNLINKED));
		unlinkButton().click();
		await flush();

		window.fetch.mockResolvedValueOnce(answer(500, { message: '' }));
		document.querySelector('.arkid-catalogue-link__undo').click();
		await flush();

		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.className).toContain('notice-error');
		expect(notice.textContent).toContain('The change could not be undone.');
		expect(document.querySelector('td.column-arkid').textContent).toBe('No viewer');
	});

	it('sends one request for a button pressed twice', async () => {
		page(true);
		window.fetch.mockResolvedValue(answer(200, UNLINKED));

		unlinkButton().click();
		unlinkButton().click();
		await flush();

		expect(window.fetch).toHaveBeenCalledTimes(1);
	});

	it('offers no undo for a product that had no viewer', async () => {
		page(true);
		window.fetch.mockResolvedValue(
			answer(200, { ...UNLINKED, previous: { embed_id: '', position: '' } })
		);

		unlinkButton().click();
		await flush();

		expect(
			document.querySelector('.arkid-catalogue-link__list-notice .arkid-catalogue-link__undo')
		).toBeNull();
	});
});

describe('the suggestion in the ARkid column', () => {
	const CHIP =
		'<span class="arkid-catalogue-link__chip"><button type="button" class="button-link arkid-catalogue-link__chip-action">Suggested viewer: Sug</button></span>';

	it('opens the dialog of the "Link viewer" of its own row', () => {
		page(false);
		document.querySelector('td.column-arkid').innerHTML = CHIP;
		const opened = jest.fn();
		document
			.querySelector('.arkid-catalogue-link__link-action')
			.addEventListener('click', opened);

		document.querySelector('.arkid-catalogue-link__chip-action').click();

		expect(opened).toHaveBeenCalledTimes(1);
	});

	it('does nothing in a row that has no such action', () => {
		document.body.innerHTML = `<table><tbody><tr id="post-13"><td class="column-arkid">${CHIP}</td></tr></tbody></table>`;

		expect(() =>
			document.querySelector('.arkid-catalogue-link__chip-action').click()
		).not.toThrow();
	});
});

describe('a viewer that the dialog that creates one has linked', () => {
	function announce(detail) {
		document.dispatchEvent(new CustomEvent(LINKED_EVENT, { detail }));
	}

	it('shows the product as linked and says that the viewer was made and linked, with an undo', () => {
		page(false);

		announce({ productId: 12, name: 'Fame stroller', data: LINKED });

		const link = document.querySelector('.arkid-catalogue-link__link-action');
		expect(link.textContent).toBe('Change viewer');
		expect(document.querySelector('td.column-arkid').textContent).toBe('#7 ARkid New Linked');
		expect(document.querySelector('.arkid-catalogue-link__unlink-wrap').hidden).toBe(false);
		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.className).toContain('notice-success');
		expect(notice.textContent).toContain('Viewer created and linked to “Fame stroller”.');
		expect(notice.querySelector('.arkid-catalogue-link__undo')).not.toBeNull();
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			'Viewer created and linked to “Fame stroller”.',
			'polite'
		);
	});

	it('keeps the warning of a link that is not in order, whoever made the viewer', () => {
		page(false);

		announce({
			productId: 12,
			name: 'Fame stroller',
			data: { ...LINKED, state: 'not_synced' },
		});

		const notice = document.querySelector('.arkid-catalogue-link__list-notice');
		expect(notice.className).toContain('notice-warning');
		expect(notice.textContent).toContain('Linked “Fame stroller”, not synced.');
	});

	it('undoes the link, which leaves the viewer in the account', async () => {
		page(false);
		announce({ productId: 12, name: 'Fame stroller', data: LINKED });
		window.fetch.mockResolvedValue(answer(200, UNLINKED));

		document.querySelector('.arkid-catalogue-link__undo').click();
		await flush();

		const [url] = window.fetch.mock.calls[0];
		expect(url).toMatch(/\/products\/12\/unlink$/);
	});

	it('shows nothing for an announcement without an answer', () => {
		page(false);

		announce({ productId: 12, name: 'Fame stroller' });
		announce(undefined);

		expect(document.querySelector('.arkid-catalogue-link__list-notice')).toBeNull();
	});
});

/* eslint-disable testing-library/no-unnecessary-act -- React's own `act`, not a Testing Library call. */

/**
 * External dependencies
 */
import { act } from 'react';

/**
 * Internal dependencies
 */
import { CREATED_EVENT, CREATE_EVENT, LINKED_EVENT } from '../../events';
import { TRIGGER_SELECTOR, openCreate, page, resetState } from '../index';

// What the dialog is given is what these tests look at; how it draws is the
// business of its own tests.
let props;
jest.mock('../CreateModal', () => ({
	CreateModal: (given) => {
		props = given;
		return null;
	},
}));
jest.mock('@wordpress/api-fetch', () => jest.fn(), { virtual: true });
jest.mock('@wordpress/components', () => ({}), { virtual: true });
jest.mock('@wordpress/i18n', () => ({ __: (text) => text }), { virtual: true });

beforeAll(() => {
	window.IS_REACT_ACT_ENVIRONMENT = true;
});

afterEach(async () => {
	// Closing twice is harmless: the dialog is gone after the first.
	await act(async () => props?.onClose());
	resetState();
	props = undefined;
	document.body.innerHTML = '';
});

function button(attributes = '') {
	document.body.innerHTML = `<div class="wrap"><h1>Viewers</h1>
		<button type="button" class="arkid-catalogue-link__create-viewer page-title-action" aria-haspopup="dialog" ${attributes}>Add viewer</button></div>`;
	return document.querySelector(TRIGGER_SELECTOR);
}

async function press(trigger) {
	await act(async () => {
		trigger.dispatchEvent(
			new window.MouseEvent('click', { bubbles: true })
		);
	});
}

async function ask(detail) {
	await act(async () => {
		document.dispatchEvent(new CustomEvent(CREATE_EVENT, { detail }));
	});
}

function listen(name) {
	const heard = [];
	const handler = (event) => heard.push(event.detail);
	document.addEventListener(name, handler);
	return { heard, stop: () => document.removeEventListener(name, handler) };
}

describe('the button', () => {
	it('opens the dialog for no product and says it is open', async () => {
		const trigger = button('data-mode="none" data-after="reload"');

		await press(trigger);

		expect(props.product).toBeNull();
		expect(props.mode).toBe('none');
		expect(trigger.getAttribute('aria-expanded')).toBe('true');
	});

	it('opens it for the product the button names, as the product edit screen does', async () => {
		const trigger = button(
			'data-mode="metabox" data-product-id="12" data-product-name="Fame stroller"'
		);

		await press(trigger);

		expect(props.product).toEqual({ id: 12, name: 'Fame stroller' });
		expect(props.mode).toBe('metabox');
	});

	it('reads a mode that it does not know, and a product id that is not one, as none', async () => {
		const trigger = button('data-mode="evil" data-product-id="-3"');

		await press(trigger);

		expect(props.mode).toBe('none');
		expect(props.product).toBeNull();
	});

	it('does not open a second dialog while one is open', async () => {
		const trigger = button('data-mode="none"');
		await press(trigger);
		const first = props;

		await press(trigger);

		expect(props).toBe(first);
	});

	it('does nothing for a click that is not on it', async () => {
		button('data-mode="none"');

		await act(async () => {
			document
				.querySelector('h1')
				.dispatchEvent(
					new window.MouseEvent('click', { bubbles: true })
				);
		});

		expect(props).toBeUndefined();
	});
});

describe('what the dialog makes', () => {
	it("is announced for the product edit screen's picker to choose, and for nothing else", async () => {
		const created = listen(CREATED_EVENT);
		const embed = { embed_id: 'new' };

		await press(
			button(
				'data-mode="metabox" data-product-id="12" data-product-name="Chair"'
			)
		);
		props.onCreated({ embed, label: 'Brand Chair' });

		expect(created.heard).toEqual([
			{ productId: 12, embed, label: 'Brand Chair' },
		]);

		await act(async () => props.onClose());
		resetState();
		await press(button('data-mode="none"'));
		props.onCreated({ embed, label: 'x' });
		expect(created.heard).toHaveLength(1);
		created.stop();
	});

	it('is announced as linked, with what the link route answered, for the Products list to show', async () => {
		const linked = listen(LINKED_EVENT);

		await ask({ productId: '12', name: 'Fame stroller', trigger: null });
		const data = { product_id: 12, linked: true };
		props.onLinked(data);

		expect(linked.heard).toEqual([
			{ productId: 12, name: 'Fame stroller', data },
		]);
		linked.stop();
	});
});

describe('the dialog of the Products list', () => {
	it("is replaced by this one for the same product, and focus goes back to the row's button", async () => {
		document.body.innerHTML = '<button id="row">Link viewer</button>';
		const row = document.getElementById('row');

		await ask({ productId: '12', name: 'Fame stroller', trigger: row });

		expect(props.mode).toBe('list');
		expect(props.product).toEqual({ id: 12, name: 'Fame stroller' });

		await act(async () => props.onClose());
		expect(row.ownerDocument.activeElement).toBe(row);
	});

	it('does not open for a product that is not one', async () => {
		await ask({ productId: 'x', name: 'n', trigger: null });

		expect(props.product).toBeNull();
	});
});

describe('closing', () => {
	it('takes the dialog away, says so and gives the focus back', async () => {
		const trigger = button('data-mode="none"');
		await press(trigger);

		await act(async () => props.onClose());

		expect(trigger.getAttribute('aria-expanded')).toBe('false');
		expect(trigger.ownerDocument.activeElement).toBe(trigger);
		// A new one can be opened.
		props = undefined;
		await press(trigger);
		expect(props).toBeDefined();
	});

	it('reloads the list once a viewer was made, so that the list shows it', async () => {
		const reload = jest.spyOn(page, 'reload').mockImplementation(() => {});
		const trigger = button('data-mode="none" data-after="reload"');
		await press(trigger);
		props.onCreated({ embed: { embed_id: 'new' }, label: 'x' });

		await act(async () => props.onClose());

		expect(reload).toHaveBeenCalledTimes(1);
		reload.mockRestore();
	});

	it('does not reload when nothing was made', async () => {
		const reload = jest.spyOn(page, 'reload').mockImplementation(() => {});
		const trigger = button('data-mode="none" data-after="reload"');
		await press(trigger);

		await act(async () => props.onClose());

		expect(reload).not.toHaveBeenCalled();
		reload.mockRestore();
	});

	it('does not reload a page that did not ask for it', async () => {
		const reload = jest.spyOn(page, 'reload').mockImplementation(() => {});
		await press(
			button(
				'data-mode="metabox" data-product-id="12" data-product-name="C"'
			)
		);
		props.onCreated({ embed: { embed_id: 'new' }, label: 'x' });

		await act(async () => props.onClose());

		expect(reload).not.toHaveBeenCalled();
		reload.mockRestore();
	});
});

describe('openCreate', () => {
	it('says whether it opened a dialog', async () => {
		let first;
		let second;
		await act(async () => {
			first = openCreate({
				productId: 0,
				name: '',
				mode: 'none',
				trigger: null,
			});
			second = openCreate({
				productId: 0,
				name: '',
				mode: 'none',
				trigger: null,
			});
		});

		expect(first).toBe(true);
		expect(second).toBe(false);
	});
});

/**
 * External dependencies
 */
import { act } from 'react';

/**
 * Internal dependencies
 */
import { FLUSH_EVENT, SAVED_EVENT } from '../../events';
import { resetState } from '../index'; // Binds the page when it is loaded.

jest.mock(
	'@wordpress/components',
	() => require('./helpers/wp-mocks').components,
	{
		virtual: true,
	}
);
jest.mock('@wordpress/i18n', () => require('./helpers/wp-mocks').i18n, {
	virtual: true,
});
jest.mock('@wordpress/a11y', () => ({ speak: jest.fn() }), { virtual: true });
jest.mock('@wordpress/api-fetch', () => jest.fn(), { virtual: true });
jest.mock('../look.scss', () => ({}), { virtual: true });

// eslint-disable-next-line import/order -- After the mocks it reads.
const apiFetch = require('@wordpress/api-fetch');

const EMBED = {
	embed_id: 'viewer-1',
	embed_url: 'https://catalogue.arkid.app/embed/xyz?source=woocommerce',
	can_edit: true,
	colors_editable: true,
	environment_editable: true,
	color_a: '#ffffff',
	color_b: '#e0e0e0',
	environment: 'env1',
	all_colors: [
		{ variant_id: 'r', name: 'Red', rgb: '#ff0000', enabled: true },
		{ variant_id: 'g', name: 'Green', rgb: '#00ff00', enabled: true },
	],
};

let button;

function addButton(attributes = {}) {
	const node = document.createElement('button');
	node.type = 'button';
	node.className = 'button-link arkid-catalogue-link__edit-look';
	node.dataset.embedId = 'viewer-1';
	node.dataset.productName = 'ARkid Chair';
	Object.entries(attributes).forEach(([name, value]) =>
		node.setAttribute(name, value)
	);
	document.body.append(node);
	return node;
}

/**
 * Wait for the requests and the renders that follow what was done, as a person
 * would.
 */
async function settle() {
	await act(async () => {
		await new Promise((resolve) => window.setTimeout(resolve, 0));
	});
}

async function click(node) {
	await act(async () => {
		node.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
	});
	await settle();
}

const dialogs = () => document.querySelectorAll('[role="dialog"]');

beforeAll(() => {
	window.IS_REACT_ACT_ENVIRONMENT = true;
});

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = { allowedHosts: ['catalogue.arkid.app'] };
	apiFetch.mockReset();
	apiFetch.mockImplementation(({ path, method, data }) => {
		if (path.endsWith('/environments')) {
			return Promise.resolve([
				{ environment: 'env1', name: 'Floor', group: '2D' },
				{ environment: 'env9', name: 'Floor', group: '3D' },
			]);
		}
		return Promise.resolve(
			method === 'POST' ? { ...EMBED, ...data } : EMBED
		);
	});
	button = addButton();
});

afterEach(async () => {
	// Close what a test left open.
	const close = document.querySelector('[aria-label="Close dialog"]');
	if (close) {
		await click(close);
	}
	document.body.innerHTML = '';
	delete window.arkidCatalogueLinkAdmin;
	resetState();
});

describe('the Edit look button', () => {
	it('opens the dialog of its viewer, and names it after the name on the button', async () => {
		await click(button);

		expect(dialogs()).toHaveLength(1);
		expect(dialogs()[0].getAttribute('aria-label')).toBe(
			'Edit look: ARkid Chair'
		);
		expect(apiFetch).toHaveBeenCalledWith({
			path: 'arkid-catalogue-link/v1/embeds/viewer-1',
		});
		expect(button.getAttribute('aria-expanded')).toBe('true');
	});

	it('asks the colour dots to send what is waiting, and waits for them', async () => {
		let release;
		const waiting = new Promise((resolve) => {
			release = resolve;
		});
		document.addEventListener(
			FLUSH_EVENT,
			(event) => event.detail.pending.push(waiting),
			{ once: true }
		);

		await click(button);
		expect(dialogs()).toHaveLength(0);
		expect(apiFetch).not.toHaveBeenCalled();

		await act(async () => release());
		await settle();

		expect(dialogs()).toHaveLength(1);
		expect(apiFetch).toHaveBeenCalled();
	});

	it('opens even if the save of a colour that was waiting fell through', async () => {
		document.addEventListener(
			FLUSH_EVENT,
			(event) =>
				event.detail.pending.push(Promise.reject(new Error('x'))),
			{ once: true }
		);

		await click(button);
		expect(dialogs()).toHaveLength(1);

		// And a button that was clicked then is not left locked for good.
		await click(document.querySelector('[aria-label="Close dialog"]'));
		await click(button);
		expect(dialogs()).toHaveLength(1);
	});

	it('opens one dialog at a time, however often it is clicked', async () => {
		await click(button);
		await click(button);
		await click(addButton());

		expect(dialogs()).toHaveLength(1);
	});

	it('takes the dialog away when it is closed, gives the focus back and can open it again', async () => {
		await click(button);

		await click(document.querySelector('[aria-label="Close dialog"]'));

		expect(dialogs()).toHaveLength(0);
		expect(document.body.children).toHaveLength(1);
		expect(button.ownerDocument.activeElement).toBe(button);
		expect(button.getAttribute('aria-expanded')).toBe('false');

		await click(button);
		expect(dialogs()).toHaveLength(1);
	});

	it('tells the page what was saved', async () => {
		const saved = jest.fn();
		document.addEventListener(SAVED_EVENT, saved);

		await click(button);
		// Another environment, and Save.
		const select = document.querySelector('select');
		const setter = Object.getOwnPropertyDescriptor(
			window.HTMLSelectElement.prototype,
			'value'
		).set;
		await act(async () => {
			setter.call(select, 'env9');
			select.dispatchEvent(new window.Event('change', { bubbles: true }));
		});
		await settle();
		const save = Array.from(document.querySelectorAll('button')).find(
			(node) => node.textContent === 'Save changes'
		);
		await click(save);

		document.removeEventListener(SAVED_EVENT, saved);
		expect(apiFetch).toHaveBeenCalledWith({
			path: 'arkid-catalogue-link/v1/embeds/viewer-1',
			method: 'POST',
			data: { environment: 'env9' },
		});
		expect(saved).toHaveBeenCalledTimes(1);
		expect(saved.mock.calls[0][0].detail.embed.environment).toBe('env9');
	});

	it('does nothing for a button without a viewer', async () => {
		button.removeAttribute('data-embed-id');

		await click(button);

		expect(dialogs()).toHaveLength(0);
		expect(apiFetch).not.toHaveBeenCalled();
	});

	it('does nothing for anything else that is clicked', async () => {
		const other = document.createElement('button');
		document.body.append(other);

		await click(other);

		expect(dialogs()).toHaveLength(0);
	});
});

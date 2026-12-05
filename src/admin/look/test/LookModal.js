/* eslint-disable testing-library/no-unnecessary-act -- `root.render` is React's own, not a Testing Library call. */

/**
 * External dependencies
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';

/**
 * Internal dependencies
 */
import { LookModal } from '../LookModal';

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

// eslint-disable-next-line import/order -- After the mocks it reads.
const { speak } = require('@wordpress/a11y');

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
		{ variant_id: 'b', name: 'Blue', rgb: '#0000ff', enabled: false },
	],
};

const ENVIRONMENTS = [
	{ environment: 'env1', name: 'Floor', group: '2D Environments' },
	{ environment: 'env2', name: 'Radial', group: '2D Environments' },
	{ environment: 'env9', name: 'Floor', group: '3D Environments' },
];

let container;
let root;

function fakeApi(overrides = {}) {
	return {
		getViewer: jest.fn(() => Promise.resolve(EMBED)),
		getEnvironments: jest.fn(() => Promise.resolve(ENVIRONMENTS)),
		saveViewer: jest.fn((id, changes) =>
			Promise.resolve({ ...EMBED, ...changes })
		),
		...overrides,
	};
}

async function show(props = {}) {
	const api = props.api || fakeApi();
	const handlers = { onClose: jest.fn(), onSaved: jest.fn() };
	await act(async () => {
		root.render(
			<LookModal
				embedId="viewer-1"
				name="ARkid Chair"
				{...handlers}
				{...props}
				api={api}
			/>
		);
	});
	return { api, ...handlers };
}

const $ = (selector) => container.querySelector(selector);
const $$ = (selector) => Array.from(container.querySelectorAll(selector));
const byText = (selector, text) =>
	$$(selector).find((node) => node.textContent.trim() === text);
// The mocks give a control the id of its label.
const cssId = (label) =>
	`${label.startsWith('Environment') ? 'select' : 'text'}-${label}`.replace(
		/ /g,
		'\\ '
	);
const field = (label) => container.querySelector(`#${cssId(label)}`);

async function click(node) {
	await act(async () => {
		node.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
	});
}

async function type(input, value) {
	const setter = Object.getOwnPropertyDescriptor(
		window.HTMLInputElement.prototype,
		'value'
	).set;
	await act(async () => {
		setter.call(input, value);
		input.dispatchEvent(new window.Event('input', { bubbles: true }));
	});
}

async function choose(select, value) {
	const setter = Object.getOwnPropertyDescriptor(
		window.HTMLSelectElement.prototype,
		'value'
	).set;
	await act(async () => {
		setter.call(select, value);
		select.dispatchEvent(new window.Event('change', { bubbles: true }));
	});
}

const save = () => byText('button', 'Save changes');

beforeAll(() => {
	window.IS_REACT_ACT_ENVIRONMENT = true;
});

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = { allowedHosts: ['catalogue.arkid.app'] };
	container = document.createElement('div');
	document.body.append(container);
	root = createRoot(container);
	speak.mockClear();
});

afterEach(async () => {
	await act(async () => root.unmount());
	container.remove();
	delete window.arkidCatalogueLinkAdmin;
});

describe('the dialog', () => {
	it('is named after the viewer and asks for the viewer and the environments', async () => {
		const { api } = await show();

		expect($('[role="dialog"]').getAttribute('aria-label')).toBe(
			'Edit look: ARkid Chair'
		);
		expect(api.getViewer).toHaveBeenCalledWith('viewer-1');
		expect(api.getEnvironments).toHaveBeenCalledTimes(1);
	});

	it('shows what the viewer has, and says that a viewer is shared', async () => {
		await show();

		expect(
			$$('input[type="checkbox"]').map((box) => [
				box.nextSibling.textContent,
				box.checked,
			])
		).toEqual([
			['Red', true],
			['Green', true],
			['Blue', false],
		]);
		expect(field('Background colour A').value).toBe('#ffffff');
		expect(field('Background colour B').value).toBe('#e0e0e0');
		expect(field('Environment').value).toBe('env1');
		expect(container.textContent).toContain(
			'A viewer can be shown on several products. A change applies to all of them.'
		);
	});

	it('offers the environments in their groups', async () => {
		await show();

		expect(
			$$('optgroup').map((group) => [
				group.label,
				Array.from(group.children, (option) => option.value),
			])
		).toEqual([
			['2D Environments', ['env1', 'env2']],
			['3D Environments', ['env9']],
		]);
	});

	it('shows the viewer beside the form, as it is saved', async () => {
		await show();

		const frame = $('iframe');
		expect(frame.src).toBe(EMBED.embed_url);
		expect(frame.title).toBe('ARkid Chair 3D viewer');
	});

	it('starts with nothing to save', async () => {
		await show();

		expect(save().getAttribute('aria-disabled')).toBe('true');
	});

	it('says that it is loading, and then that the viewer could not be loaded, with a way to try again', async () => {
		let reject;
		const api = fakeApi({
			getViewer: jest.fn(
				() =>
					new Promise((resolve, fail) => {
						reject = fail;
					})
			),
		});
		await show({ api });
		expect($('.arkid-catalogue-link__look-loading')).not.toBeNull();

		await act(async () =>
			reject({ message: 'ARkid could not be reached.' })
		);

		expect($('.notice-error').textContent).toBe(
			'ARkid could not be reached.'
		);
		expect(save()).toBeUndefined();

		api.getViewer.mockResolvedValue(EMBED);
		await click(byText('button', 'Try again'));
		expect(field('Environment').value).toBe('env1');
	});

	it('has a message of its own when the viewer cannot be loaded and says nothing', async () => {
		await show({
			api: fakeApi({ getViewer: jest.fn(() => Promise.reject({})) }),
		});

		expect($('.notice-error').textContent).toBe(
			'The viewer could not be loaded.'
		);
	});

	it('still lets the colours be edited when the environments could not be loaded', async () => {
		await show({
			api: fakeApi({
				getEnvironments: jest.fn(() => Promise.reject({})),
			}),
		});

		expect(field('Environment').disabled).toBe(true);
		expect(container.textContent).toContain(
			'The environments could not be loaded, so the environment cannot be changed now.'
		);
		expect($$('input[type="checkbox"]')[0].disabled).toBe(false);
	});

	it('keeps an environment ARkid no longer lists, and shows it as the one that is chosen', async () => {
		await show({
			api: fakeApi({
				getViewer: jest.fn(() =>
					Promise.resolve({ ...EMBED, environment: 'env77' })
				),
			}),
		});

		const select = field('Environment');
		expect(select.value).toBe('env77');
		expect(select.firstChild.value).toBe('env77');
	});
});

describe('the colours to show', () => {
	it('can be switched, and then saved', async () => {
		const { api, onSaved } = await show();

		await click($$('input[type="checkbox"]')[2]);
		expect($$('input[type="checkbox"]')[2].checked).toBe(true);
		expect(save().getAttribute('aria-disabled')).toBeNull();
		await click(save());

		expect(api.saveViewer).toHaveBeenCalledWith('viewer-1', {
			variants: ['r', 'g', 'b'],
		});
		expect(onSaved).toHaveBeenCalledTimes(1);
	});

	it('cannot all be hidden, and the person is told', async () => {
		await show();
		const [red, green] = $$('input[type="checkbox"]');

		await click(green);
		await click(red);

		expect(red.checked).toBe(true);
		expect(container.textContent).toContain(
			'A viewer has to show at least one colour.'
		);
		expect(
			container.querySelector('.arkid-catalogue-link__look-error')
				.textContent
		).toBe('A viewer has to show at least one colour.');
		expect(speak).toHaveBeenCalledWith(
			'A viewer has to show at least one colour.',
			'assertive'
		);
	});

	it('are drawn in a colour only when it is one', async () => {
		await show({
			api: fakeApi({
				getViewer: jest.fn(() =>
					Promise.resolve({
						...EMBED,
						all_colors: [
							{
								variant_id: 'r',
								name: 'Red',
								rgb: 'url(https://evil.example/x)',
								enabled: true,
							},
							{
								variant_id: 'g',
								name: 'Green',
								rgb: '#00FF00',
								enabled: true,
							},
						],
					})
				),
			}),
		});

		const [bad, good] = $$(
			'.arkid-catalogue-link__look-colors .color-indicator'
		);
		expect(bad.getAttribute('data-color')).toBe('');
		expect(good.getAttribute('data-color')).toBe('#00ff00');
		expect(container.innerHTML).not.toContain('evil.example');
	});
});

describe('the background colours', () => {
	it('take a colour in either form and send it as ARkid takes it', async () => {
		const { api } = await show();

		await type(field('Background colour A'), '#F0A');
		await type(field('Background colour B'), '#112233');
		await click(save());

		expect(api.saveViewer).toHaveBeenCalledWith('viewer-1', {
			color_a: '#ff00aa',
			color_b: '#112233',
		});
	});

	it('say in words what is wrong, and block the save', async () => {
		await show();

		await type(field('Background colour A'), '#12');

		expect(field('Background colour A').getAttribute('aria-invalid')).toBe(
			'true'
		);
		expect(container.textContent).toContain(
			'Enter a colour as #rrggbb or #rgb.'
		);
		expect(save().getAttribute('aria-disabled')).toBe('true');

		await type(field('Background colour A'), '#123');
		expect(container.textContent).not.toContain(
			'Enter a colour as #rrggbb or #rgb.'
		);
		expect(save().getAttribute('aria-disabled')).toBeNull();
	});

	it('block the save of a change somewhere else while one of them is wrong', async () => {
		await show();

		await choose(field('Environment'), 'env9');
		await type(field('Background colour B'), 'red');

		expect(save().getAttribute('aria-disabled')).toBe('true');
	});

	it('show the colour they hold', async () => {
		await show();

		await type(field('Background colour A'), '#0F0');

		expect(
			$$(
				'.arkid-catalogue-link__look-color .color-indicator'
			)[0].getAttribute('data-color')
		).toBe('#00ff00');
	});
});

describe('saving', () => {
	it('sends only what changed', async () => {
		const { api } = await show();

		await choose(field('Environment'), 'env9');
		await click(save());

		expect(api.saveViewer).toHaveBeenCalledWith('viewer-1', {
			environment: 'env9',
		});
	});

	it('says it was saved, starts from what ARkid answered, and loads the preview again', async () => {
		const { onSaved } = await show();
		const before = $('iframe');

		await choose(field('Environment'), 'env9');
		await click(save());

		expect($('.notice-success').textContent).toContain('Saved.');
		expect(field('Environment').value).toBe('env9');
		expect(save().getAttribute('aria-disabled')).toBe('true');
		expect($('iframe')).not.toBe(before);
		expect(onSaved.mock.calls[0][0].environment).toBe('env9');
	});

	it('does not send a second time what was saved', async () => {
		const { api } = await show();

		await choose(field('Environment'), 'env9');
		await click(save());
		await click(save());

		expect(api.saveViewer).toHaveBeenCalledTimes(1);
	});

	it('puts what the server said is wrong at the field, and keeps what was typed', async () => {
		const api = fakeApi({
			saveViewer: jest.fn(() =>
				Promise.reject({
					message: 'Set by the <b>design</b>.',
					data: { errors: { color_a: 'Set by the <b>design</b>.' } },
				})
			),
		});
		const { onSaved } = await show({ api });

		await type(field('Background colour A'), '#000000');
		await click(save());

		expect($('.notice-error').textContent).toContain(
			'Set by the <b>design</b>.'
		);
		expect($('.notice-error b')).toBeNull();
		expect(
			container.querySelector('.arkid-catalogue-link__look-error')
				.textContent
		).toBe('Set by the <b>design</b>.');
		expect(field('Background colour A').value).toBe('#000000');
		expect(onSaved).not.toHaveBeenCalled();
	});

	it('has words of its own for a refusal that says nothing', async () => {
		await show({
			api: fakeApi({
				saveViewer: jest.fn(() => Promise.reject(undefined)),
			}),
		});

		await choose(field('Environment'), 'env9');
		await click(save());

		expect($('.notice-error').textContent).toContain(
			'The changes could not be saved.'
		);
	});

	it('clears the words of an old refusal when something is edited', async () => {
		await show({
			api: fakeApi({
				saveViewer: jest.fn(() =>
					Promise.reject({
						message: 'No.',
						data: { errors: { environment: 'No.' } },
					})
				),
			}),
		});

		await choose(field('Environment'), 'env9');
		await click(save());
		expect($('.notice-error')).not.toBeNull();

		await choose(field('Environment'), 'env2');
		expect($('.notice-error')).toBeNull();
	});

	it('cannot be closed while a request is out', async () => {
		let resolve;
		const api = fakeApi({
			saveViewer: jest.fn(
				() =>
					new Promise((done) => {
						resolve = done;
					})
			),
		});
		const { onClose } = await show({ api });

		await choose(field('Environment'), 'env9');
		await click(save());
		await click(byText('button', 'Close'));
		expect(onClose).not.toHaveBeenCalled();
		expect(byText('button', 'Saving…').getAttribute('aria-busy')).toBe(
			'true'
		);

		await act(async () => resolve({ ...EMBED, environment: 'env9' }));
		await click(byText('button', 'Close'));
		expect(onClose).toHaveBeenCalledTimes(1);
	});
});

describe('a viewer the API key may not change', () => {
	const READ_ONLY = { ...EMBED, can_edit: false };

	it('is shown, and says that it can still be linked', async () => {
		await show({
			api: fakeApi({
				getViewer: jest.fn(() => Promise.resolve(READ_ONLY)),
			}),
		});

		expect($('.notice-info').textContent).toContain(
			'You can still link it to products.'
		);
		expect($$('input[type="checkbox"]').every((box) => box.disabled)).toBe(
			true
		);
		expect(field('Background colour A').disabled).toBe(true);
		expect(field('Environment').disabled).toBe(true);
		expect(save().getAttribute('aria-disabled')).toBe('true');
	});
});

describe('a viewer whose design fixes some of it', () => {
	it('shows the colours and the environment it fixes, and says why they cannot be changed', async () => {
		await show({
			api: fakeApi({
				getViewer: jest.fn(() =>
					Promise.resolve({
						...EMBED,
						colors_editable: false,
						environment_editable: false,
					})
				),
			}),
		});

		expect(field('Background colour A').disabled).toBe(true);
		expect(field('Background colour B').disabled).toBe(true);
		expect(field('Environment').disabled).toBe(true);
		expect(
			$$('.help').filter(
				(help) =>
					help.textContent === 'Set by the design of the viewer.'
			)
		).toHaveLength(3);
		// The colours to show are not background colours.
		expect($$('input[type="checkbox"]')[0].disabled).toBe(false);
	});
});

describe('closing', () => {
	it('is asked for by the close button of the dialog and by the Close button', async () => {
		const { onClose } = await show();

		await click($('[aria-label="Close dialog"]'));
		await click(byText('button', 'Close'));

		expect(onClose).toHaveBeenCalledTimes(2);
	});
});

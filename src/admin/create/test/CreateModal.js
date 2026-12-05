/* eslint-disable testing-library/no-unnecessary-act -- `root.render` is React's own, not a Testing Library call. */

/**
 * External dependencies
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';

/**
 * Internal dependencies
 */
import {
	forgetCreated,
	recallCreated,
	rememberCreated,
} from '../../created-memory';
import { CreateModal } from '../CreateModal';
import vectors from '../../../../tests/fixtures/urls/thumbnail-vectors.json';

jest.mock(
	'@wordpress/components',
	() => require('../../look/test/helpers/wp-mocks').components,
	{ virtual: true }
);
jest.mock(
	'@wordpress/i18n',
	() => require('../../look/test/helpers/wp-mocks').i18n,
	{ virtual: true }
);
jest.mock('@wordpress/api-fetch', () => jest.fn(), { virtual: true });

const CATALOGUE = {
	products: [
		{
			product_id: 'p-demo',
			name: 'Product Demo',
			brand_name: 'ARkid Studio',
			type: 'pdp',
			image: 'https://cloud.arkid.app/demo.webp',
			suggested: false,
		},
		{
			product_id: 'p-fame',
			name: 'Fame',
			brand_name: 'Maxi-Cosi',
			type: 'pdp',
			image: 'https://cloud.arkid.app/fame.webp',
			suggested: true,
		},
		{
			product_id: 'p-toucan',
			name: 'Toucan',
			brand_name: 'Maxi-Cosi',
			type: 'pdp',
			image: '',
			suggested: false,
		},
		{
			product_id: 'p-room',
			name: 'Experience Room',
			brand_name: 'Zeta',
			type: 'exp',
			image: '',
			suggested: false,
		},
	],
	suggested_id: 'p-fame',
};

const MODELS = {
	'p-fame': {
		product_id: 'p-fame',
		name: 'Fame',
		brand_name: 'Maxi-Cosi',
		type: 'pdp',
		image: 'https://cloud.arkid.app/fame.webp',
		variants: [
			{ variant_id: 'v-copper', name: 'Copper', rgb: '#b55f39' },
			{ variant_id: 'v-moon', name: 'Moon', rgb: '#929498' },
		],
		colors_editable: true,
		environment_editable: true,
		color_a: '#ffffff',
		color_b: '#ededed',
		environment: 'env9',
	},
	'p-demo': {
		product_id: 'p-demo',
		name: 'Product Demo',
		brand_name: 'ARkid Studio',
		type: 'pdp',
		image: 'https://cloud.arkid.app/demo.webp',
		variants: [{ variant_id: 'v-demo', name: 'Demo', rgb: '#000000' }],
		colors_editable: false,
		environment_editable: false,
		color_a: '#ffffff',
		color_b: '#ededed',
		environment: 'env9',
	},
	'p-room': {
		product_id: 'p-room',
		name: 'Experience Room',
		brand_name: 'Zeta',
		type: 'exp',
		image: '',
		variants: [{ variant_id: 'v-room', name: 'Room', rgb: '#cccccc' }],
		colors_editable: true,
		environment_editable: true,
		color_a: '#ffffff',
		color_b: '#ededed',
		environment: 'env9',
	},
};

const ENVIRONMENTS = [
	{ environment: 'env9', name: 'Floor', group: '3D Environments' },
	{ environment: 'env0', name: 'None', group: 'No Environment' },
];

const CREATED = {
	embed_id: 'new-viewer',
	brand_name: 'Maxi-Cosi',
	product_name: 'Fame',
};

const LINKED = {
	product_id: 12,
	linked: true,
	embed_id: 'new-viewer',
	state: 'linked',
	label: '#9 Maxi-Cosi Fame',
	previous: { embed_id: '', position: '' },
	cell: '',
};

let container;
let root;

function fakeApi(overrides = {}) {
	return {
		getCatalogue: jest.fn(() => Promise.resolve(CATALOGUE)),
		getCatalogueProduct: jest.fn((id) => Promise.resolve(MODELS[id])),
		getEnvironments: jest.fn(() => Promise.resolve(ENVIRONMENTS)),
		createViewer: jest.fn(() =>
			Promise.resolve({ embed: CREATED, label: '#9 Maxi-Cosi Fame' })
		),
		linkProduct: jest.fn(() => Promise.resolve({ ok: true, data: LINKED })),
		getViewer: jest.fn(() => Promise.resolve(CREATED)),
		...overrides,
	};
}

async function settle() {
	for (let i = 0; i < 4; i++) {
		await act(async () => {
			await Promise.resolve();
		});
	}
}

async function show(props = {}) {
	const api = props.api || fakeApi();
	const handlers = {
		onClose: jest.fn(),
		onCreated: jest.fn(),
		onLinked: jest.fn(),
	};
	await act(async () => {
		root.render(
			<CreateModal
				product={{ id: 12, name: 'Fame stroller' }}
				mode="list"
				{...handlers}
				{...props}
				api={api}
			/>
		);
	});
	await settle();
	return { api, ...handlers };
}

const $ = (selector) => container.querySelector(selector);
const $$ = (selector) => Array.from(container.querySelectorAll(selector));
const byText = (selector, text) =>
	$$(selector).find((node) => node.textContent.trim() === text);
// The words of the notice, without the button that dismisses it.
const said = () => $('.notice-error').firstChild.textContent;
const select = (label) => container.querySelector(`#select-${label}`);

async function click(node) {
	await act(async () => {
		node.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
	});
	await settle();
}

async function choose(node, value) {
	const setter = Object.getOwnPropertyDescriptor(
		window.HTMLSelectElement.prototype,
		'value'
	).set;
	await act(async () => {
		setter.call(node, value);
		node.dispatchEvent(new window.Event('change', { bubbles: true }));
	});
	await settle();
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

const radio = (kind) => $(`input[type="radio"][value="${kind}"]`);
const proceed = () => byText('button', 'Continue');
const create = () => byText('button', 'Create viewer');

beforeAll(() => {
	window.IS_REACT_ACT_ENVIRONMENT = true;
});

beforeEach(() => {
	window.sessionStorage.clear();
	// What the server hands the script as `thumbnailHosts`.
	window.arkidCatalogueLinkAdmin = { thumbnailHosts: vectors.hosts };
	container = document.createElement('div');
	document.body.append(container);
	root = createRoot(container);
});

afterEach(async () => {
	await act(async () => root.unmount());
	container.remove();
	delete window.arkidCatalogueLinkAdmin;
});

describe('choosing the model', () => {
	it('is named for the product and starts on the model its name matches', async () => {
		const { api } = await show();

		expect($('[role="dialog"]').getAttribute('aria-label')).toBe(
			'Create a viewer for “Fame stroller”'
		);
		expect(api.getCatalogue).toHaveBeenCalledWith(12);
		expect(radio('pdp').checked).toBe(true);
		expect(select('Brand').value).toBe('Maxi-Cosi');
		expect(select('Model').value).toBe('p-fame');
		expect(api.getCatalogueProduct).toHaveBeenCalledWith('p-fame');
		expect(
			byText('button', 'Maxi-Cosi Fame').getAttribute('aria-pressed')
		).toBe('true');
	});

	it('shows the colours of the model, all of them shown, and the look it starts with', async () => {
		await show();

		expect(
			$$('input[type="checkbox"]').map((box) => [
				box.nextSibling.textContent,
				box.checked,
			])
		).toEqual([
			['Copper', true],
			['Moon', true],
		]);
		expect($('#text-Background\\ colour\\ A').value).toBe('#ffffff');
		expect($('#text-Background\\ colour\\ B').value).toBe('#ededed');
		expect(select('Environment').value).toBe('env9');
		expect(proceed().getAttribute('aria-disabled')).toBeNull();
	});

	it('says that a viewer can count against the plan before anything is chosen', async () => {
		await show();

		expect(container.textContent).toContain(
			'Creating a viewer can count against your ARkid plan.'
		);
	});

	it('puts the suggested models first and marks them', async () => {
		await show();

		expect(
			$$('select#select-Model optgroup').map((group) => [
				group.label,
				Array.from(group.children, (option) => option.textContent),
			])
		).toEqual([
			['Suggested', ['Fame']],
			['Other models', ['Toucan']],
		]);
	});

	it('does not start on a model for a viewer that is for no product', async () => {
		// The server suggests nothing without a product.
		const api = fakeApi({
			getCatalogue: jest.fn(() =>
				Promise.resolve({
					products: CATALOGUE.products.map((item) => ({
						...item,
						suggested: false,
					})),
					suggested_id: '',
				})
			),
		});
		await show({ api, product: null, mode: 'none' });

		expect(api.getCatalogue).toHaveBeenCalledWith(0);
		expect(select('Model').value).toBe('');
		expect(api.getCatalogueProduct).not.toHaveBeenCalled();
		expect(proceed().getAttribute('aria-disabled')).toBe('true');
		expect($('[role="dialog"]').getAttribute('aria-label')).toBe(
			'Create a viewer'
		);
	});

	it('offers a type that has no models, and cannot be chosen', async () => {
		await show();

		expect(radio('asm').disabled).toBe(true);
		expect(radio('exp').disabled).toBe(false);
		expect(container.textContent).toContain('0 models available');
		expect(container.textContent).toContain('1 model available');
	});

	it('goes to another type, keeping a brand that has models of it and dropping the model', async () => {
		const api = fakeApi({
			getCatalogue: jest.fn(() =>
				Promise.resolve({
					...CATALOGUE,
					products: [
						...CATALOGUE.products,
						{
							product_id: 'p-maxi-exp',
							name: 'Maxi Room',
							brand_name: 'Maxi-Cosi',
							type: 'exp',
							image: '',
							suggested: false,
						},
					],
				})
			),
		});
		await show({ api });

		await click(radio('exp'));

		expect(radio('exp').checked).toBe(true);
		expect(select('Brand').value).toBe('Maxi-Cosi');
		expect(select('Model').value).toBe('');
		expect($$('input[type="checkbox"]')).toHaveLength(0);
		expect(proceed().getAttribute('aria-disabled')).toBe('true');
	});

	it('goes to another type, dropping a brand that has no models of it', async () => {
		await show();

		await click(radio('exp'));

		expect(select('Brand').value).toBe('');
		expect(select('Model').disabled).toBe(true);
		expect(
			Array.from(select('Brand').options, (option) => option.value)
		).toEqual(['', 'Zeta']);
	});

	it('takes the model of a suggestion in one click, across brands and types', async () => {
		const api = fakeApi();
		await show({
			api,
			product: { id: 12, name: 'Room' },
		});
		await click(radio('exp'));
		expect(select('Model').value).toBe('');

		await click(byText('button', 'Maxi-Cosi Fame'));

		expect(radio('pdp').checked).toBe(true);
		expect(select('Model').value).toBe('p-fame');
	});

	it("loads a brand's model whole when it is chosen", async () => {
		const { api } = await show({ product: null, mode: 'none' });

		await choose(select('Brand'), 'ARkid Studio');
		await choose(select('Model'), 'p-demo');

		expect(api.getCatalogueProduct).toHaveBeenCalledWith('p-demo');
		expect(
			$('.arkid-catalogue-link__create-image').getAttribute('src')
		).toBe('https://cloud.arkid.app/demo.webp');
	});

	it("shows the picture of a model only from one of ARkid's hosts", async () => {
		const api = fakeApi({
			getCatalogueProduct: jest.fn((id) =>
				Promise.resolve({
					...MODELS[id],
					image: 'https://evil.arkid.app/demo.webp',
				})
			),
		});
		await show({ api, product: null, mode: 'none' });

		await choose(select('Brand'), 'ARkid Studio');
		await choose(select('Model'), 'p-demo');

		expect(api.getCatalogueProduct).toHaveBeenCalledWith('p-demo');
		expect($('.arkid-catalogue-link__create-image')).toBeNull();
	});

	it('shows what the design of a model fixes, and does not let it be set', async () => {
		await show({ product: null, mode: 'none' });

		await choose(select('Brand'), 'ARkid Studio');
		await choose(select('Model'), 'p-demo');

		expect($('#text-Background\\ colour\\ A').disabled).toBe(true);
		expect(select('Environment').disabled).toBe(true);
		expect(container.textContent).toContain(
			'Set by the design of the viewer.'
		);
	});

	it('says so when the catalogue cannot be loaded, and loads it again on request', async () => {
		let fail = true;
		const api = fakeApi({
			getCatalogue: jest.fn(() =>
				fail
					? Promise.reject({ message: 'ARkid could not be reached.' })
					: Promise.resolve(CATALOGUE)
			),
		});
		await show({ api });

		expect(container.textContent).toContain('ARkid could not be reached.');

		fail = false;
		await click(byText('button', 'Try again'));

		expect(api.getCatalogue).toHaveBeenCalledTimes(2);
		expect(select('Model').value).toBe('p-fame');
	});

	it('says so when the model cannot be loaded, and loads it again on request', async () => {
		let fail = true;
		const api = fakeApi({
			getCatalogueProduct: jest.fn((id) =>
				fail
					? Promise.reject({ message: 'No such product.' })
					: Promise.resolve(MODELS[id])
			),
		});
		await show({ api });

		expect(container.textContent).toContain('No such product.');
		expect($$('input[type="checkbox"]')).toHaveLength(0);

		fail = false;
		await click(byText('button', 'Try again'));

		expect($$('input[type="checkbox"]')).toHaveLength(2);
	});

	it('goes on without the environments when they cannot be loaded', async () => {
		await show({
			api: fakeApi({
				getEnvironments: jest.fn(() =>
					Promise.reject(new Error('down'))
				),
			}),
		});

		expect(select('Environment').disabled).toBe(true);
		expect(proceed().getAttribute('aria-disabled')).toBeNull();
	});

	it('says an empty catalogue has nothing to make', async () => {
		await show({
			api: fakeApi({
				getCatalogue: jest.fn(() =>
					Promise.resolve({ products: [], suggested_id: '' })
				),
			}),
		});

		expect(container.textContent).toContain(
			'The ARkid catalogue has no products your account can make a viewer of.'
		);
		expect(proceed()).toBeUndefined();
	});

	it('does not let the last colour be hidden, and says why', async () => {
		await show();

		await click($$('input[type="checkbox"]')[0]);
		expect($$('input[type="checkbox"]').map((box) => box.checked)).toEqual([
			false,
			true,
		]);
		await click($$('input[type="checkbox"]')[1]);

		expect($$('input[type="checkbox"]').map((box) => box.checked)).toEqual([
			false,
			true,
		]);
		expect(container.textContent).toContain(
			'A viewer has to show at least one colour.'
		);
	});

	it('cannot go on with a background colour that is not one', async () => {
		await show();

		await type($('#text-Background\\ colour\\ A'), 'red');

		expect(proceed().getAttribute('aria-disabled')).toBe('true');
		expect(container.textContent).toContain(
			'Enter a colour as #rrggbb or #rgb.'
		);
	});
});

describe('confirming', () => {
	it('says what is about to be made and that it counts against the plan, and makes nothing yet', async () => {
		const { api } = await show();

		await click(proceed());

		expect($('h2').textContent).toBe('Create this viewer?');
		expect(container.ownerDocument.activeElement).toBe($('h2'));
		expect(container.textContent).toContain('Maxi-Cosi Fame');
		expect(container.textContent).toContain('Copper, Moon');
		expect(container.textContent).toContain('2 of 2');
		expect(container.textContent).toContain('Floor');
		expect(container.textContent).toContain(
			'Creating this viewer counts against your ARkid plan.'
		);
		expect(container.textContent).toContain(
			'It is linked to “Fame stroller” at once.'
		);
		expect(api.createViewer).not.toHaveBeenCalled();
	});

	it('goes back to the form with what was set', async () => {
		await show();
		await click($$('input[type="checkbox"]')[1]);
		await click(proceed());

		await click(byText('button', 'Back'));

		expect($('h2').textContent).toBe('Choose a model');
		expect($$('input[type="checkbox"]').map((box) => box.checked)).toEqual([
			true,
			false,
		]);
		expect(select('Model').value).toBe('p-fame');
	});

	it('says where a viewer for no product goes, and where one for the edit screen does', async () => {
		await show({ product: null, mode: 'none' });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());
		expect(container.textContent).toContain(
			'It is not linked to a product.'
		);
	});

	it('says that the edit screen links it when the product is updated', async () => {
		await show({ mode: 'metabox' });
		await click(proceed());

		expect(container.textContent).toContain(
			'It is chosen for “Fame stroller” and linked when you update the product.'
		);
	});
});

describe('creating', () => {
	it('sends the model, the colours in their order and the look, once', async () => {
		const { api, onCreated } = await show({ product: null, mode: 'none' });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await type($('#text-Background\\ colour\\ A'), '#ABC');
		await choose(select('Environment'), 'env0');
		await click(proceed());

		const button = create();
		await act(async () => {
			button.dispatchEvent(
				new window.MouseEvent('click', { bubbles: true })
			);
			button.dispatchEvent(
				new window.MouseEvent('click', { bubbles: true })
			);
		});
		await settle();

		expect(api.createViewer).toHaveBeenCalledTimes(1);
		expect(api.createViewer).toHaveBeenCalledWith({
			product_id: 'p-fame',
			variants: ['v-copper', 'v-moon'],
			color_a: '#aabbcc',
			color_b: '#ededed',
			environment: 'env0',
		});
		expect(onCreated).toHaveBeenCalledWith({
			embed: CREATED,
			label: '#9 Maxi-Cosi Fame',
		});
	});

	it('leaves a viewer for no product made and says that it is not linked', async () => {
		const { api, onClose } = await show({ product: null, mode: 'none' });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());

		await click(create());

		expect($('h2').textContent).toBe('The viewer was created');
		expect(container.textContent).toContain(
			'Created the viewer “Maxi-Cosi Fame”.'
		);
		expect(container.textContent).toContain(
			'It is not linked to a product yet.'
		);
		expect(api.linkProduct).not.toHaveBeenCalled();
		expect(onClose).not.toHaveBeenCalled();

		await click(byText('button', 'Close'));
		expect(onClose).toHaveBeenCalledTimes(1);
	});

	it('does not send what the design of the model fixes', async () => {
		const { api } = await show({ product: null, mode: 'none' });
		await choose(select('Brand'), 'ARkid Studio');
		await choose(select('Model'), 'p-demo');
		await click(proceed());

		await click(create());

		expect(api.createViewer).toHaveBeenCalledWith({
			product_id: 'p-demo',
			variants: ['v-demo'],
		});
	});

	it('shows what ARkid says as text, with its field errors, and makes nothing', async () => {
		const api = fakeApi({
			createViewer: jest.fn(() =>
				Promise.reject({
					message: 'Set by the <b>design</b>.',
					data: { errors: { color_a: 'Not <i>that</i> colour.' } },
				})
			),
		});
		const { onCreated } = await show({ api });
		await click(proceed());

		await click(create());

		expect($('h2').textContent).toBe('Choose a model');
		expect(container.textContent).toContain('Set by the <b>design</b>.');
		expect(container.textContent).toContain('Not <i>that</i> colour.');
		expect(container.querySelector('b')).toBeNull();
		expect(container.querySelector('i')).toBeNull();
		expect(onCreated).not.toHaveBeenCalled();
		expect(recallCreated(12)).toBe('');
	});

	it('says a plan with no room as the notice of the form, and lets it be tried again', async () => {
		let refuse = true;
		const api = fakeApi({
			createViewer: jest.fn(() =>
				refuse
					? Promise.reject({
							message:
								'Your ARkid plan does not allow another viewer. ARkid says: Your plan allows 10 products.',
							data: { status: 402 },
						})
					: Promise.resolve({ embed: CREATED, label: 'x' })
			),
		});
		await show({ api, mode: 'none', product: null });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());
		await click(create());

		expect(container.textContent).toContain(
			'Your ARkid plan does not allow another viewer.'
		);
		expect($('.notice-error')).not.toBeNull();

		refuse = false;
		await click(proceed());
		await click(create());

		expect($('h2').textContent).toBe('The viewer was created');
		expect(api.createViewer).toHaveBeenCalledTimes(2);
	});

	it.each([
		[
			'the connection drops',
			{ code: 'fetch_error', message: 'You are probably offline.' },
		],
		[
			'a web server answers with a page and not JSON',
			{
				code: 'invalid_json',
				message: 'The response is not a valid JSON response.',
			},
		],
	])(
		'says the viewer may exist when %s, and where to look before a second try',
		async (when, error) => {
			const api = fakeApi({
				createViewer: jest.fn(() => Promise.reject(error)),
			});
			const { onCreated } = await show({
				api,
				mode: 'none',
				product: null,
			});
			await choose(select('Brand'), 'Maxi-Cosi');
			await choose(select('Model'), 'p-fame');
			await click(proceed());
			await click(create());

			const notice = said();
			expect(notice).toContain('may have been created');
			expect(notice).toContain('WooCommerce → ARkid Viewers');
			expect(notice).toContain('a second try can make a second viewer');
			// Not the browser's words, which say nothing about the viewer.
			expect(notice).not.toContain(error.message);
			// Nothing is known to have been made, and the form is still there.
			expect(onCreated).not.toHaveBeenCalled();
			expect($('h2').textContent).toBe('Choose a model');
			expect(api.createViewer).toHaveBeenCalledTimes(1);
		}
	);

	it('shows the words of the site when ARkid did not confirm the viewer', async () => {
		const sentence =
			'ARkid did not confirm the viewer, so it may have been created. Check WooCommerce → ARkid Viewers before you try again: a second try can make a second viewer.';
		const api = fakeApi({
			createViewer: jest.fn(() =>
				Promise.reject({
					code: 'arkid_catalogue_link_create_unconfirmed',
					message: sentence,
					data: { status: 502 },
				})
			),
		});
		await show({ api, mode: 'none', product: null });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());
		await click(create());

		expect(said()).toBe(sentence);
	});

	it('does not say the viewer may exist when the site refused the request', async () => {
		const api = fakeApi({
			createViewer: jest.fn(() =>
				Promise.reject({
					code: 'rest_cookie_invalid_nonce',
					message: 'Cookie check failed',
					data: { status: 403 },
				})
			),
		});
		await show({ api, mode: 'none', product: null });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());
		await click(create());

		expect(said()).toBe('Cookie check failed');
	});

	it('cannot be closed while the request is out', async () => {
		let release;
		const api = fakeApi({
			createViewer: jest.fn(
				() =>
					new Promise((resolve) => {
						release = () => resolve({ embed: CREATED, label: 'x' });
					})
			),
		});
		const { onClose } = await show({ api, product: null, mode: 'none' });
		await choose(select('Brand'), 'Maxi-Cosi');
		await choose(select('Model'), 'p-fame');
		await click(proceed());

		await click(create());
		await click($('button[aria-label="Close dialog"]'));

		expect(onClose).not.toHaveBeenCalled();
		expect(byText('button', 'Creating…').getAttribute('aria-busy')).toBe(
			'true'
		);

		await act(async () => release());
		await settle();
		await click($('button[aria-label="Close dialog"]'));
		expect(onClose).toHaveBeenCalledTimes(1);
	});
});

describe('a viewer for a product of the Products list', () => {
	it('is linked to the product at once, and the dialog closes', async () => {
		const { api, onLinked, onClose, onCreated } = await show();
		await click(proceed());

		await click(create());

		expect(api.createViewer).toHaveBeenCalledTimes(1);
		expect(api.linkProduct).toHaveBeenCalledWith(12, 'new-viewer');
		expect(onCreated).toHaveBeenCalledTimes(1);
		expect(onLinked).toHaveBeenCalledWith(LINKED);
		expect(onClose).toHaveBeenCalledTimes(1);
		expect(recallCreated(12)).toBe(
			'',
			'The link is confirmed, so it is forgotten.'
		);
	});

	it('remembers a viewer that could not be linked and links that one on the next try, never another', async () => {
		let fail = true;
		const api = fakeApi({
			linkProduct: jest.fn(() =>
				fail
					? Promise.resolve({
							ok: false,
							message: 'The session ran out.',
						})
					: Promise.resolve({ ok: true, data: LINKED })
			),
		});
		const { onLinked, onClose } = await show({ api });
		await click(proceed());

		await click(create());

		expect(onClose).not.toHaveBeenCalled();
		expect($('h2').textContent).toBe(
			'A viewer is waiting for this product'
		);
		expect(container.textContent).toContain(
			'The viewer exists, but it could not be linked to “Fame stroller”: The session ran out.'
		);
		expect(container.textContent).toContain('Maxi-Cosi Fame');
		expect(recallCreated(12)).toBe('new-viewer');

		fail = false;
		await click(byText('button', 'Link viewer'));

		expect(api.createViewer).toHaveBeenCalledTimes(1);
		expect(api.linkProduct).toHaveBeenCalledTimes(2);
		expect(api.linkProduct).toHaveBeenLastCalledWith(12, 'new-viewer');
		expect(onLinked).toHaveBeenCalledWith(LINKED);
		expect(onClose).toHaveBeenCalledTimes(1);
		expect(recallCreated(12)).toBe('');
	});

	it('finds a viewer made before when it is opened again for the same product, and links it', async () => {
		rememberCreated(12, 'new-viewer');
		const { api, onLinked, onClose } = await show();

		expect(api.getViewer).toHaveBeenCalledWith('new-viewer');
		expect(api.getCatalogue).not.toHaveBeenCalled();
		expect($('h2').textContent).toBe(
			'A viewer is waiting for this product'
		);
		expect(container.textContent).toContain('Maxi-Cosi Fame');

		await click(byText('button', 'Link viewer'));

		expect(api.createViewer).not.toHaveBeenCalled();
		expect(api.linkProduct).toHaveBeenCalledWith(12, 'new-viewer');
		expect(onLinked).toHaveBeenCalledWith(LINKED);
		expect(onClose).toHaveBeenCalledTimes(1);
	});

	it('makes another viewer instead when that is asked for, and forgets the one it had', async () => {
		rememberCreated(12, 'new-viewer');
		const { api } = await show();

		await click(byText('button', 'Create another viewer'));

		expect(recallCreated(12)).toBe('');
		expect(api.getCatalogue).toHaveBeenCalledTimes(1);
		expect($('h2').textContent).toBe('Choose a model');
	});

	it('forgets a viewer that ARkid no longer has and goes on to the form', async () => {
		rememberCreated(12, 'gone-viewer');
		const { api } = await show({
			api: fakeApi({
				getViewer: jest.fn(() =>
					Promise.reject({ data: { status: 404 }, message: 'Gone.' })
				),
			}),
		});

		expect(recallCreated(12)).toBe('');
		expect(api.getCatalogue).toHaveBeenCalledTimes(1);
		expect($('h2').textContent).toBe('Choose a model');
	});

	it('offers to link a remembered viewer even when ARkid cannot be asked about it', async () => {
		rememberCreated(12, 'new-viewer');
		await show({
			api: fakeApi({
				getViewer: jest.fn(() =>
					Promise.reject({ data: { status: 502 }, message: 'Down.' })
				),
			}),
		});

		expect($('h2').textContent).toBe(
			'A viewer is waiting for this product'
		);
		expect(container.textContent).toContain('new-viewer');
		expect(byText('button', 'Link viewer')).toBeDefined();
	});

	it('does not look for a viewer made for another product', async () => {
		rememberCreated(99, 'other-viewer');
		const { api } = await show();

		expect(api.getViewer).not.toHaveBeenCalled();
		expect($('h2').textContent).toBe('Choose a model');
	});
});

describe('a viewer for the product edit screen', () => {
	it('is announced to the picker, not linked, and remembered until the product is saved', async () => {
		const { api, onCreated, onLinked } = await show({ mode: 'metabox' });
		await click(proceed());

		await click(create());

		expect(onCreated).toHaveBeenCalledWith({
			embed: CREATED,
			label: '#9 Maxi-Cosi Fame',
		});
		expect(api.linkProduct).not.toHaveBeenCalled();
		expect(onLinked).not.toHaveBeenCalled();
		expect(container.textContent).toContain(
			'It is chosen for this product. It is linked when you update the product.'
		);
		expect(recallCreated(12)).toBe('new-viewer');
	});

	it('offers the viewer that was made before, to choose it again, when the page was left unsaved', async () => {
		rememberCreated(12, 'new-viewer');
		const { api, onCreated, onClose } = await show({ mode: 'metabox' });

		await click(byText('button', 'Use this viewer'));

		expect(api.createViewer).not.toHaveBeenCalled();
		expect(api.linkProduct).not.toHaveBeenCalled();
		expect(onCreated).toHaveBeenCalledWith({
			embed: CREATED,
			label: 'Maxi-Cosi Fame',
		});
		expect(onClose).toHaveBeenCalledTimes(1);
	});

	it('forgets nothing it did not make', () => {
		rememberCreated(12, 'a');
		forgetCreated(99);

		expect(recallCreated(12)).toBe('a');
	});
});

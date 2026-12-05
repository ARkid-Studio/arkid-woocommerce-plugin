/**
 * Internal dependencies
 */
import {
	NO_BRAND,
	TYPES,
	brandKey,
	brandsOf,
	buildBody,
	canCreate,
	chooseType,
	firstType,
	lookOf,
	modelName,
	productsOf,
	startChoice,
	typeCounts,
} from '../create-state';

const row = (id, name, brand, type, suggested = false) => ({
	product_id: id,
	name,
	brand_name: brand,
	type,
	image: '',
	suggested,
});

const CATALOGUE = [
	row('a', 'Zebra', 'Acme', 'pdp'),
	row('b', 'Apple', 'Acme', 'pdp'),
	row('c', 'Mid', 'Acme', 'pdp', true),
	row('d', 'Room', 'Acme', 'exp'),
	row('e', 'Chair', 'béta', 'pdp'),
	row('f', 'Orphan', '', 'pdp'),
	row('g', 'Strange', 'Acme', 'xyz'),
];

describe('typeCounts and firstType', () => {
	it('counts the models of each type and leaves a type nobody has at 0', () => {
		expect(typeCounts(CATALOGUE)).toEqual({ pdp: 5, exp: 1, asm: 0 });
		expect(typeCounts([])).toEqual({ pdp: 0, exp: 0, asm: 0 });
	});

	it('ignores a type the dialog does not know instead of counting it as NaN', () => {
		expect(
			Object.values(typeCounts(CATALOGUE)).every(Number.isInteger)
		).toBe(true);
	});

	it('picks the first type, in the order products, experiences, assembly, that has models', () => {
		expect(TYPES).toEqual(['pdp', 'exp', 'asm']);
		expect(firstType({ pdp: 0, exp: 2, asm: 1 })).toBe('exp');
		expect(firstType({ pdp: 3, exp: 2, asm: 1 })).toBe('pdp');
		expect(firstType({ pdp: 0, exp: 0, asm: 0 })).toBe('');
	});
});

describe('brandsOf', () => {
	it('lists the brands of a type once, sorted as a person sorts names', () => {
		expect(brandsOf(CATALOGUE, 'pdp')).toEqual(
			['Acme', 'béta', NO_BRAND].sort((x, y) =>
				x.localeCompare(y, undefined, { sensitivity: 'base' })
			)
		);
		expect(brandsOf(CATALOGUE, 'exp')).toEqual(['Acme']);
		expect(brandsOf(CATALOGUE, 'asm')).toEqual([]);
	});

	it('keeps a model whose brand has no name reachable', () => {
		expect(brandKey(row('x', 'n', '', 'pdp'))).toBe(NO_BRAND);
		expect(brandsOf(CATALOGUE, 'pdp')).toContain(NO_BRAND);
		expect(
			productsOf(CATALOGUE, 'pdp', NO_BRAND).map((p) => p.product_id)
		).toEqual(['f']);
	});
});

describe('productsOf', () => {
	it('puts the suggested models first and the others by name', () => {
		expect(productsOf(CATALOGUE, 'pdp', 'Acme').map((p) => p.name)).toEqual(
			['Mid', 'Apple', 'Zebra']
		);
	});

	it('keeps the suggested ones in the order of the match', () => {
		const ranked = [
			row('1', 'Second', 'Acme', 'pdp', true),
			row('2', 'First', 'Acme', 'pdp', true),
		];

		expect(
			productsOf(ranked, 'pdp', 'Acme').map((p) => p.product_id)
		).toEqual(['1', '2']);
	});

	it('is empty for a brand that has none of the type', () => {
		expect(productsOf(CATALOGUE, 'exp', 'béta')).toEqual([]);
	});
});

describe('startChoice', () => {
	it('starts on the suggested model with its type and brand', () => {
		expect(startChoice(CATALOGUE, 'd')).toEqual({
			type: 'exp',
			brand: 'Acme',
			productId: 'd',
		});
	});

	it('starts on the first type with nothing chosen when nothing is suggested', () => {
		expect(startChoice(CATALOGUE, '')).toEqual({
			type: 'pdp',
			brand: '',
			productId: '',
		});
		expect(startChoice([row('d', 'Room', 'Acme', 'exp')], '')).toEqual({
			type: 'exp',
			brand: '',
			productId: '',
		});
	});

	it('does not start on a suggestion the catalogue no longer has, or of a type it cannot show', () => {
		expect(startChoice(CATALOGUE, 'gone').productId).toBe('');
		expect(startChoice(CATALOGUE, 'g').productId).toBe('');
	});

	it('has no type for an empty catalogue', () => {
		expect(startChoice([], '')).toEqual({
			type: '',
			brand: '',
			productId: '',
		});
	});
});

describe('chooseType', () => {
	it('keeps the brand that has models of the new type and drops the model', () => {
		expect(
			chooseType(
				CATALOGUE,
				{ type: 'pdp', brand: 'Acme', productId: 'a' },
				'exp'
			)
		).toEqual({ type: 'exp', brand: 'Acme', productId: '' });
	});

	it('drops a brand that has none', () => {
		expect(
			chooseType(
				CATALOGUE,
				{ type: 'pdp', brand: 'béta', productId: 'e' },
				'exp'
			)
		).toEqual({ type: 'exp', brand: '', productId: '' });
	});
});

describe('lookOf', () => {
	const product = {
		variants: [
			{ variant_id: 'v1', name: 'Red', rgb: '#ff0000' },
			{ variant_id: 'v2', name: 'Blue', rgb: '#0000ff' },
		],
		color_a: '#ffffff',
		color_b: '#ededed',
		environment: 'env9',
	};

	it('shows every colour of the model, in its order, with the look the account starts with', () => {
		expect(lookOf(product)).toEqual({
			colors: [
				{
					variant_id: 'v1',
					name: 'Red',
					rgb: '#ff0000',
					enabled: true,
				},
				{
					variant_id: 'v2',
					name: 'Blue',
					rgb: '#0000ff',
					enabled: true,
				},
			],
			colorA: '#ffffff',
			colorB: '#ededed',
			environment: 'env9',
		});
	});

	it('survives a model with nothing in it', () => {
		expect(lookOf({})).toEqual({
			colors: [],
			colorA: '',
			colorB: '',
			environment: '',
		});
		expect(
			lookOf({ variants: [null, { name: 'no id' }, { variant_id: '' }] })
				.colors
		).toEqual([]);
	});
});

describe('buildBody and canCreate', () => {
	const product = {
		product_id: 'p',
		colors_editable: true,
		environment_editable: true,
	};
	const start = {
		colors: [
			{ variant_id: 'v1', name: 'Red', rgb: '#f00', enabled: true },
			{ variant_id: 'v2', name: 'Blue', rgb: '#00f', enabled: false },
			{ variant_id: 'v3', name: 'Green', rgb: '#0f0', enabled: true },
		],
		colorA: '#ffffff',
		colorB: '#EDEDED',
		environment: 'env9',
	};

	it('sends the colours that are shown in their order, the look and the model', () => {
		expect(buildBody(product, start)).toEqual({
			product_id: 'p',
			variants: ['v1', 'v3'],
			color_a: '#ffffff',
			color_b: '#ededed',
			environment: 'env9',
		});
	});

	it('writes a short colour as ARkid takes it', () => {
		expect(buildBody(product, { ...start, colorA: ' #AbC ' }).color_a).toBe(
			'#aabbcc'
		);
	});

	it('leaves out what is not a colour or not set, since ARkid takes no empty colour', () => {
		const body = buildBody(product, {
			...start,
			colorA: '',
			colorB: 'red',
			environment: '',
		});

		expect(body).toEqual({ product_id: 'p', variants: ['v1', 'v3'] });
	});

	it('leaves out what the design of the model fixes', () => {
		const body = buildBody(
			{ ...product, colors_editable: false, environment_editable: false },
			start
		);

		expect(body).toEqual({ product_id: 'p', variants: ['v1', 'v3'] });
	});

	it('can be created with colours shown and no background colour that was typed wrong', () => {
		expect(canCreate(start, start)).toBe(true);
		expect(canCreate(start, { ...start, colorA: '#12' })).toBe(false);
		expect(canCreate(start, { ...start, colorB: '' })).toBe(false);
		expect(
			canCreate(start, {
				...start,
				colors: start.colors.map((color) => ({
					...color,
					enabled: false,
				})),
			})
		).toBe(false);
	});

	it('does not hold against the form a colour it started with and ARkid keeps', () => {
		const odd = { ...start, colorA: 'transparent' };

		expect(canCreate(odd, odd)).toBe(true);
	});
});

describe('modelName', () => {
	it('is the brand and the model, without the gaps of a part that is missing', () => {
		expect(modelName('Maxi-Cosi', 'Fame')).toBe('Maxi-Cosi Fame');
		expect(modelName('', 'Fame')).toBe('Fame');
		expect(modelName(undefined, undefined)).toBe('');
		expect(modelName('  ', ' Fame ')).toBe('Fame');
	});
});

/**
 * Internal dependencies
 */
import {
	buildChanges,
	canSave,
	formOf,
	groupEnvironments,
	invalidColors,
	isUnoffered,
	normalizeColor,
} from '../look-state';

const EMBED = {
	embed_id: 'viewer-1',
	can_edit: true,
	colors_editable: true,
	environment_editable: true,
	color_a: '#ffffff',
	color_b: '#E0E0E0',
	environment: 'env1',
	all_colors: [
		{ variant_id: 'r', name: 'Red', rgb: '#ff0000', enabled: true },
		{ variant_id: 'g', name: 'Green', rgb: '#00ff00', enabled: true },
		{ variant_id: 'b', name: 'Blue', rgb: '#0000ff', enabled: false },
	],
};

function make(overrides = {}, embed = EMBED) {
	const initial = formOf(embed);
	return { initial, form: { ...initial, ...overrides }, embed };
}

describe('normalizeColor', () => {
	it.each([
		['#ffffff', '#ffffff'],
		['#FFFFFF', '#ffffff'],
		['  #A1b2C3 ', '#a1b2c3'],
		['#fa0', '#ffaa00'],
		['#FA0', '#ffaa00'],
		['#abc', '#aabbcc'],
		['', null],
		['fff', null],
		['#ffff', null],
		['#fffff', null],
		['#fffffff', null],
		['#ggg', null],
		['red', null],
		['rgb(1,2,3)', null],
		['#fff;color:red', null],
		[null, null],
		[undefined, null],
		[255, null],
	])('%p -> %p', (given, expected) => {
		expect(normalizeColor(given)).toBe(expected);
	});
});

describe('formOf', () => {
	it('starts with what the viewer has', () => {
		const form = formOf(EMBED);

		expect(form.colorA).toBe('#ffffff');
		expect(form.colorB).toBe('#E0E0E0');
		expect(form.environment).toBe('env1');
		expect(form.colors.map((color) => color.variant_id)).toEqual([
			'r',
			'g',
			'b',
		]);
		expect(form.colors.map((color) => color.enabled)).toEqual([
			true,
			true,
			false,
		]);
	});

	it('copes with a viewer that has less', () => {
		expect(formOf({})).toEqual({
			colors: [],
			colorA: '',
			colorB: '',
			environment: '',
		});
		expect(formOf(null).colors).toEqual([]);
	});
});

describe('buildChanges', () => {
	it('is nothing for a form nobody touched', () => {
		const { initial, form, embed } = make();

		expect(buildChanges(initial, form, embed)).toEqual({});
	});

	it('sends the colours to show, in display order, when they changed', () => {
		const { initial, embed } = make();
		const colors = initial.colors.map((color) => ({
			...color,
			enabled: color.variant_id !== 'r',
		}));

		expect(buildChanges(initial, { ...initial, colors }, embed)).toEqual({
			variants: ['g', 'b'],
		});
	});

	it('sends a background colour in the form ARkid takes, and only the one that changed', () => {
		const { initial, embed } = make();

		expect(
			buildChanges(initial, { ...initial, colorA: '#F00' }, embed)
		).toEqual({ color_a: '#ff0000' });
		expect(
			buildChanges(initial, { ...initial, colorB: '#0a0b0c' }, embed)
		).toEqual({ color_b: '#0a0b0c' });
	});

	it('does not send a colour that is the same in other words', () => {
		const { initial, embed } = make();

		expect(
			buildChanges(
				initial,
				{ ...initial, colorA: '#FFF', colorB: '#e0e0e0' },
				embed
			)
		).toEqual({});
	});

	it('does not send a colour that cannot be sent', () => {
		const { initial, embed } = make();

		expect(
			buildChanges(
				initial,
				{ ...initial, colorA: '#ff', colorB: '' },
				embed
			)
		).toEqual({});
	});

	it('sends the environment when it changed', () => {
		const { initial, embed } = make();

		expect(
			buildChanges(initial, { ...initial, environment: 'env9' }, embed)
		).toEqual({ environment: 'env9' });
	});

	/**
	 * A viewer made in the configurator can have an environment that it no longer
	 * offers. Saving another field must not send it, or ARkid would refuse the
	 * whole write.
	 */
	it('leaves an environment that ARkid no longer offers alone', () => {
		const { initial, embed } = make({}, { ...EMBED, environment: 'env77' });
		const colors = initial.colors.map((color) => ({
			...color,
			enabled: color.variant_id === 'r',
		}));

		expect(
			buildChanges(initial, { ...initial, colors, colorA: '#000' }, embed)
		).toEqual({ variants: ['r'], color_a: '#000000' });
	});

	it('never sends what the design of the viewer fixes', () => {
		const embed = {
			...EMBED,
			colors_editable: false,
			environment_editable: false,
		};
		const { initial } = make({}, embed);

		expect(
			buildChanges(
				initial,
				{
					...initial,
					colorA: '#000',
					colorB: '#111',
					environment: 'env9',
				},
				embed
			)
		).toEqual({});
	});

	it('does not send an empty environment', () => {
		const { initial, embed } = make();

		expect(
			buildChanges(initial, { ...initial, environment: '' }, embed)
		).toEqual({});
	});
});

describe('invalidColors', () => {
	it('is wrong once a colour was changed to something that is none', () => {
		const { initial } = make();

		expect(invalidColors(initial, { ...initial, colorA: '#ff' })).toEqual({
			colorA: true,
			colorB: false,
		});
		expect(invalidColors(initial, { ...initial, colorB: '' })).toEqual({
			colorA: false,
			colorB: true,
		});
	});

	it('is fine for a colour in either form, and for one nobody touched', () => {
		const { initial } = make();

		expect(invalidColors(initial, { ...initial, colorA: '#FA0' })).toEqual({
			colorA: false,
			colorB: false,
		});
		expect(invalidColors(initial, initial)).toEqual({
			colorA: false,
			colorB: false,
		});
	});

	it('does not blame the colour a viewer has, even if ARkid kept it in a form that is none', () => {
		const { initial } = make({}, { ...EMBED, color_a: '' });

		expect(invalidColors(initial, initial).colorA).toBe(false);
	});
});

describe('canSave', () => {
	it('needs a change', () => {
		const { initial, form, embed } = make();

		expect(canSave(initial, form, embed)).toBe(false);
		expect(canSave(initial, { ...form, environment: 'env9' }, embed)).toBe(
			true
		);
	});

	it('is blocked by a colour that is wrong, whatever else changed', () => {
		const { initial, embed } = make();

		expect(
			canSave(
				initial,
				{ ...initial, colorA: '#zz', environment: 'env9' },
				embed
			)
		).toBe(false);
	});

	it('is blocked for a viewer the API key may not change', () => {
		const embed = { ...EMBED, can_edit: false };
		const { initial } = make({}, embed);

		expect(
			canSave(initial, { ...initial, environment: 'env9' }, embed)
		).toBe(false);
	});

	it('is blocked when all that changed is fixed by the design', () => {
		const embed = { ...EMBED, colors_editable: false };
		const { initial } = make({}, embed);

		expect(canSave(initial, { ...initial, colorA: '#000' }, embed)).toBe(
			false
		);
	});
});

describe('groupEnvironments', () => {
	it('keeps the order of the groups and of what is in them', () => {
		const list = [
			{ environment: 'env1', name: 'Floor', group: '2D' },
			{ environment: 'env9', name: 'Floor', group: '3D' },
			{ environment: 'env2', name: 'Radial', group: '2D' },
		];

		expect(
			groupEnvironments(list).map(([group, items]) => [
				group,
				items.map((item) => item.environment),
			])
		).toEqual([
			['2D', ['env1', 'env2']],
			['3D', ['env9']],
		]);
	});

	it('is empty for no environments', () => {
		expect(groupEnvironments([])).toEqual([]);
	});
});

describe('isUnoffered', () => {
	const list = [{ environment: 'env1', name: 'Floor', group: '2D' }];

	it('is true for an environment ARkid does not list', () => {
		expect(isUnoffered(list, 'env77')).toBe(true);
	});

	it('is false for one it lists, and for none', () => {
		expect(isUnoffered(list, 'env1')).toBe(false);
		expect(isUnoffered(list, '')).toBe(false);
	});
});

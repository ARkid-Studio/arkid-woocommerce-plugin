/**
 * ARkid Catalogue Link — the dialog that creates a viewer, as data.
 *
 * Which models there are of each type and brand, what the dialog starts with,
 * what the look form of a new viewer starts with and what is sent to create it.
 * No React and no `@wordpress/*` here, so every rule can be tested on its own;
 * the components only show what these decide.
 */

/**
 * Internal dependencies
 */
import { enabledVariants } from '../color-saver';
import { invalidColors, normalizeColor } from '../look/look-state';

/** The types of viewer, in the order they are offered: products, experiences, assembly instructions. */
export const TYPES = ['pdp', 'exp', 'asm'];

/** The value of the brand dropdown for a model whose brand has no name. */
export const NO_BRAND = '__arkid_no_brand__';

/**
 * The value of the brand dropdown for a model.
 *
 * @param {Object} product A row of the catalogue.
 * @return {string} The brand's name, or `NO_BRAND`.
 */
export function brandKey(product) {
	return typeof product.brand_name === 'string' && product.brand_name !== ''
		? product.brand_name
		: NO_BRAND;
}

/**
 * How many models of each type the catalogue has.
 *
 * @param {Array} products The rows of the catalogue.
 * @return {Object<string, number>} The count by type; a type nothing has is 0.
 */
export function typeCounts(products) {
	const counts = Object.fromEntries(TYPES.map((type) => [type, 0]));
	products.forEach((product) => {
		if (product.type in counts) {
			counts[product.type] += 1;
		}
	});

	return counts;
}

/**
 * The first type that has models, '' when none has.
 *
 * @param {Object<string, number>} counts What `typeCounts()` says.
 * @return {string} The type.
 */
export function firstType(counts) {
	return TYPES.find((type) => counts[type] > 0) || '';
}

/**
 * The brands that have models of a type, by name.
 *
 * @param {Array}  products The rows of the catalogue.
 * @param {string} type     The type.
 * @return {string[]} The brand keys, sorted as a person sorts names.
 */
export function brandsOf(products, type) {
	const names = new Set(
		products
			.filter((product) => product.type === type)
			.map((product) => brandKey(product))
	);

	return [...names].sort((a, b) =>
		a.localeCompare(b, undefined, { sensitivity: 'base' })
	);
}

/**
 * The models of a type and brand: the ones suggested for the product first, in
 * the order of the match, then the others by name.
 *
 * @param {Array}  products The rows of the catalogue, suggested ones first.
 * @param {string} type     The type.
 * @param {string} brand    The brand key.
 * @return {Array} The rows.
 */
export function productsOf(products, type, brand) {
	const rows = products.filter(
		(product) => product.type === type && brandKey(product) === brand
	);
	const suggested = rows.filter((product) => product.suggested);
	const others = rows
		.filter((product) => !product.suggested)
		.sort((a, b) =>
			a.name.localeCompare(b.name, undefined, { sensitivity: 'base' })
		);

	return [...suggested, ...others];
}

/**
 * What the dialog starts with: the model the product's name matches, with its
 * type and brand, or the first type that has models and nothing chosen.
 *
 * @param {Array}  products    The rows of the catalogue.
 * @param {string} suggestedId The model the server found, or ''.
 * @return {{type: string, brand: string, productId: string}} The choice.
 */
export function startChoice(products, suggestedId) {
	const suggested = products.find(
		(product) =>
			product.product_id === suggestedId && TYPES.includes(product.type)
	);
	if (suggested) {
		return {
			type: suggested.type,
			brand: brandKey(suggested),
			productId: suggested.product_id,
		};
	}

	return { type: firstType(typeCounts(products)), brand: '', productId: '' };
}

/**
 * The choice after another type was picked: the brand stays when it has models
 * of the type, the model goes.
 *
 * @param {Array}  products The rows of the catalogue.
 * @param {Object} choice   The choice so far.
 * @param {string} type     The type that was picked.
 * @return {{type: string, brand: string, productId: string}} The choice.
 */
export function chooseType(products, choice, type) {
	return {
		type,
		brand: brandsOf(products, type).includes(choice.brand)
			? choice.brand
			: '',
		productId: '',
	};
}

/**
 * What the look form of a new viewer starts with: every colour of the model
 * shown, and the look the account's new viewers start with.
 *
 * @param {Object} product The model, whole.
 * @return {{colors: Array, colorA: string, colorB: string, environment: string}} The form's values.
 */
export function lookOf(product) {
	const variants = Array.isArray(product.variants) ? product.variants : [];

	return {
		colors: variants
			.filter(
				(variant) =>
					variant &&
					typeof variant.variant_id === 'string' &&
					variant.variant_id !== ''
			)
			.map((variant) => ({
				variant_id: variant.variant_id,
				name: typeof variant.name === 'string' ? variant.name : '',
				rgb: typeof variant.rgb === 'string' ? variant.rgb : '',
				enabled: true,
			})),
		colorA: typeof product.color_a === 'string' ? product.color_a : '',
		colorB: typeof product.color_b === 'string' ? product.color_b : '',
		environment:
			typeof product.environment === 'string' ? product.environment : '',
	};
}

/**
 * Whether the viewer can be created: the model is known, at least one colour is
 * shown and no background colour that was typed is wrong.
 *
 * @param {Object} initial What the form started with.
 * @param {Object} form    What it holds now.
 * @return {boolean} Whether it can.
 */
export function canCreate(initial, form) {
	const wrong = invalidColors(initial, form);

	return (
		enabledVariants(form.colors).length > 0 &&
		!wrong.colorA &&
		!wrong.colorB
	);
}

/**
 * The request that creates the viewer.
 *
 * The colours to show always go, in their order. A background colour and the
 * environment go only where the model lets a viewer set them, and only when
 * they are something: ARkid takes no empty colour.
 *
 * @param {Object} product The model, whole.
 * @param {Object} form    What the form holds.
 * @return {{product_id: string, variants: string[], color_a?: string, color_b?: string, environment?: string}} The body.
 */
export function buildBody(product, form) {
	const body = {
		product_id: product.product_id,
		variants: enabledVariants(form.colors),
	};

	if (product.colors_editable !== false) {
		const colorA = normalizeColor(form.colorA);
		const colorB = normalizeColor(form.colorB);
		if (colorA) {
			body.color_a = colorA;
		}
		if (colorB) {
			body.color_b = colorB;
		}
	}
	if (product.environment_editable !== false && form.environment !== '') {
		body.environment = form.environment;
	}

	return body;
}

/**
 * The name a model or a viewer is known by in a sentence: "Brand Model".
 *
 * @param {string} brand The brand's name.
 * @param {string} name  The model's name.
 * @return {string} The name.
 */
export function modelName(brand, name) {
	return [brand, name]
		.filter((part) => typeof part === 'string' && part.trim() !== '')
		.join(' ')
		.trim();
}

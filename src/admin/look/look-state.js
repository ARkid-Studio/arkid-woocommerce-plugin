/**
 * ARkid Catalogue Link — the look form of a viewer, as data.
 *
 * What the form starts with, what a change of it is worth, which of its fields
 * are wrong. No React and no `@wordpress/*` here, so every rule can be tested
 * on its own; `LookForm.js` only shows them.
 */

/**
 * Internal dependencies
 */
import { colorsOf, enabledVariants } from '../color-saver';

/**
 * A colour as `#rrggbb`, or null when it is none.
 *
 * Takes `#rrggbb` and `#rgb`, in either case and with white space round it, as
 * the configurator does; ARkid takes only the long form.
 *
 * @param {*} value What was typed.
 * @return {string|null} The colour in lower case, or null.
 */
export function normalizeColor(value) {
	if (typeof value !== 'string') {
		return null;
	}

	const color = value.trim().toLowerCase();
	if (/^#[0-9a-f]{6}$/.test(color)) {
		return color;
	}

	const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(color);

	return short
		? `#${short[1]}${short[1]}${short[2]}${short[2]}${short[3]}${short[3]}`
		: null;
}

/**
 * What the form shows for a viewer.
 *
 * @param {Object} embed The viewer as the route sends it.
 * @return {{colors: Array, colorA: string, colorB: string, environment: string}} The form's values.
 */
export function formOf(embed) {
	return {
		colors: colorsOf(embed) || [],
		colorA: typeof embed?.color_a === 'string' ? embed.color_a : '',
		colorB: typeof embed?.color_b === 'string' ? embed.color_b : '',
		environment:
			typeof embed?.environment === 'string' ? embed.environment : '',
	};
}

/**
 * Which of the two background colours cannot be sent.
 *
 * A colour is only wrong once it was changed: the one a viewer has is not
 * checked, because what ARkid keeps is what it keeps. A cleared field is wrong
 * too, since ARkid takes no empty colour.
 *
 * @param {Object} initial What the form started with.
 * @param {Object} form    What it holds now.
 * @return {{colorA: boolean, colorB: boolean}} Whether each is wrong.
 */
export function invalidColors(initial, form) {
	const wrong = (field) =>
		form[field] !== initial[field] && normalizeColor(form[field]) === null;

	return { colorA: wrong('colorA'), colorB: wrong('colorB') };
}

/**
 * What of the form differs from the viewer, in the words of ARkid's write.
 *
 * Only what changed is sent. A viewer whose environment the configurator no
 * longer offers keeps it while the person edits something else, and a field a
 * design fixes is never in the request, whatever it holds.
 *
 * @param {Object} initial What the form started with.
 * @param {Object} form    What it holds now.
 * @param {Object} embed   The viewer: what it allows.
 * @return {{variants?: string[], color_a?: string, color_b?: string, environment?: string}} The fields to send.
 */
export function buildChanges(initial, form, embed) {
	const changes = {};

	const now = enabledVariants(form.colors);
	const before = enabledVariants(initial.colors);
	if (now.length !== before.length || now.some((id, i) => id !== before[i])) {
		changes.variants = now;
	}

	if (embed.colors_editable !== false) {
		[
			['color_a', 'colorA'],
			['color_b', 'colorB'],
		].forEach(([field, key]) => {
			const color = normalizeColor(form[key]);
			if (color !== null && color !== normalizeColor(initial[key])) {
				changes[field] = color;
			}
		});
	}

	if (
		embed.environment_editable !== false &&
		form.environment !== '' &&
		form.environment !== initial.environment
	) {
		changes.environment = form.environment;
	}

	return changes;
}

/**
 * Whether the form can be saved: there is a change, nothing in it is wrong,
 * and the viewer may be changed at all.
 *
 * @param {Object} initial What the form started with.
 * @param {Object} form    What it holds now.
 * @param {Object} embed   The viewer: what it allows.
 * @return {boolean} Whether it can.
 */
export function canSave(initial, form, embed) {
	const wrong = invalidColors(initial, form);

	return (
		embed.can_edit === true &&
		!wrong.colorA &&
		!wrong.colorB &&
		Object.keys(buildChanges(initial, form, embed)).length > 0
	);
}

/**
 * The environments in their groups, both in the order ARkid lists them.
 *
 * @param {Array} environments The answer of the route: `{environment, name, group}` each.
 * @return {Array<[string, Array]>} The groups, each with its name and its environments.
 */
export function groupEnvironments(environments) {
	const groups = new Map();
	environments.forEach((environment) => {
		groups.set(environment.group, [
			...(groups.get(environment.group) || []),
			environment,
		]);
	});

	return [...groups];
}

/**
 * Whether the viewer has an environment that ARkid no longer lists, which the
 * form has to keep offering or it would look as if the viewer had none.
 *
 * @param {Array}  environments The answer of the route.
 * @param {string} current      The viewer's environment.
 * @return {boolean} Whether it is one.
 */
export function isUnoffered(environments, current) {
	return (
		current !== '' &&
		!environments.some((environment) => environment.environment === current)
	);
}

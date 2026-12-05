/**
 * The colours of a viewer, as a row of dots, for the pieces of the admin that
 * are built in the browser (the picker's results and the meta box preview).
 *
 * The same markup and classes as PHP's `Admin\ColorDots`, which renders the
 * viewers table: one dot per colour of the product, in display order. A colour
 * the viewer shows is filled; one it hides keeps its colour and is struck
 * through. Each dot says its state in words too, so it never depends on colour.
 *
 * Where the person may change the viewer the dots are buttons (`interactive`):
 * pressed is shown, not pressed is hidden, and `dots-editor.js` saves the clicks.
 */

/**
 * A colour that is safe to use as a CSS value, or ''. Only `#rgb` and `#rrggbb`
 * are accepted, as in PHP, so nothing else can ride into a style.
 *
 * @param {*} rgb The colour as ARkid sends it.
 * @return {string} The colour, lower case, or ''.
 */
export function safeColor(rgb) {
	return typeof rgb === 'string' &&
		/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(rgb)
		? rgb.toLowerCase()
		: '';
}

/**
 * What a dot says about its colour: "Copper: shown" or "Copper: hidden".
 *
 * @param {string}  name  The colour's name.
 * @param {boolean} shown Whether the viewer shows it.
 * @param {Object}  i18n  The translated templates, `%s` for the name.
 * @return {string} The label.
 */
export function dotLabel(name, shown, i18n = {}) {
	const template =
		(shown ? i18n.colorShown : i18n.colorHidden) ||
		(shown ? '%s: shown' : '%s: hidden');
	// A function, not a string: in a replacement string `$&` is a pattern, and
	// colour names are free text.
	return template.replace('%s', () => name);
}

/**
 * What a dot that is a button says in its tooltip: its state, and what a click does.
 *
 * @param {string}  name  The colour's name.
 * @param {boolean} shown Whether the viewer shows it.
 * @param {Object}  i18n  The translated templates, `%s` for the name.
 * @return {string} The label.
 */
export function dotActionLabel(name, shown, i18n = {}) {
	const template =
		(shown ? i18n.colorShownAction : i18n.colorHiddenAction) ||
		(shown
			? '%s: shown. Click to hide it.'
			: '%s: hidden. Click to show it.');
	return template.replace('%s', () => name);
}

/**
 * Make a dot say what its colour is and whether the viewer shows it.
 *
 * Sets the class, the state, the name and the tooltip, for a picture and for a
 * button; a button's name is the colour's, and its state is `aria-pressed`.
 *
 * @param {HTMLElement} dot   The dot.
 * @param {string}      name  The colour's name.
 * @param {boolean}     shown Whether the viewer shows it.
 * @param {Object}      i18n  The translated templates.
 */
export function setDotState(dot, name, shown, i18n = {}) {
	dot.classList.toggle('is-hidden', !shown);
	dot.dataset.state = shown ? 'shown' : 'hidden';
	dot.dataset.name = name;

	if (dot.hasAttribute('data-interactive')) {
		dot.setAttribute('aria-pressed', shown ? 'true' : 'false');
		dot.setAttribute('aria-label', name);
		dot.title = dotActionLabel(name, shown, i18n);
		return;
	}

	const label = dotLabel(name, shown, i18n);
	dot.setAttribute('aria-label', label);
	dot.title = label;
}

/**
 * What a row of dots that are buttons is called: "Colours of Felix Tower", or
 * "Colours" without a name.
 *
 * @param {string=} name The viewer's name.
 * @param {Object}  i18n The translated templates.
 * @return {string} The label.
 */
export function groupLabel(name, i18n = {}) {
	if (!name) {
		return i18n.colorsGroup || 'Colours';
	}
	return (i18n.colorsGroupNamed || 'Colours of %s').replace('%s', () => name);
}

/**
 * The dots of a viewer, or null when its product has no colours.
 *
 * Built with the DOM, not with markup: names come from ARkid.
 *
 * @param {Array}    colors              The viewer's `all_colors`.
 * @param {Object}   i18n                The translated templates.
 * @param {Object=}  options
 * @param {string=}  options.embedId     The viewer the dots belong to: every row of dots for it on a page changes together.
 * @param {boolean=} options.interactive Whether the dots are buttons. They are not without the id of the viewer and of each colour, which a save needs.
 * @param {string=}  options.name        Names the viewer, so that the row of buttons is told apart from the others on the page.
 * @return {HTMLElement|null} The row of dots.
 */
export function buildColorDots(colors, i18n = {}, options = {}) {
	if (!Array.isArray(colors) || !colors.length) {
		return null;
	}

	const { embedId = '' } = options;
	const interactive =
		options.interactive === true &&
		embedId !== '' &&
		colors.every(
			(color) =>
				color &&
				typeof color.variant_id === 'string' &&
				color.variant_id !== ''
		);

	const wrapper = document.createElement('span');
	wrapper.className = 'arkid-catalogue-link__dots';
	if (embedId) {
		wrapper.dataset.embedId = embedId;
	}
	if (interactive) {
		wrapper.setAttribute('role', 'group');
		wrapper.setAttribute('aria-label', groupLabel(options.name, i18n));
	}

	colors.forEach((color) => {
		if (!color || typeof color.name !== 'string') {
			return;
		}
		const shown = color.enabled !== false;
		const dot = document.createElement(interactive ? 'button' : 'span');
		dot.className = 'arkid-catalogue-link__dot';
		if (interactive) {
			dot.type = 'button';
			dot.setAttribute('data-interactive', '');
		} else {
			dot.setAttribute('role', 'img');
		}
		setDotState(dot, color.name, shown, i18n);
		if (typeof color.variant_id === 'string') {
			dot.dataset.variantId = color.variant_id;
		}
		const css = safeColor(color.rgb);
		if (css) {
			dot.style.setProperty('--arkid-dot', css);
		}
		wrapper.appendChild(dot);
	});

	return wrapper.childElementCount ? wrapper : null;
}

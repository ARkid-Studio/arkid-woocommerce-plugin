/**
 * Stand-ins for the WordPress packages that are not installed here.
 *
 * `@wordpress/components`, `@wordpress/i18n`, `@wordpress/api-fetch` and
 * `@wordpress/a11y` reach the page as the globals `wp.*` (the build marks them
 * external), so they are not in `node_modules` and Jest cannot load them. These
 * are just enough of each to render the dialog: plain elements with the labels,
 * values and states the real controls give them. What they prove is what the
 * dialog does with them; that the real controls draw well is the browser
 * tests' business (`tests/e2e/specs/edit-look.spec.js`).
 */

const React = require('react');

const h = React.createElement;

function Modal({ title, children, onRequestClose }) {
	return h(
		'div',
		{ role: 'dialog', 'aria-label': title },
		h('h1', null, title),
		h('button', {
			type: 'button',
			'aria-label': 'Close dialog',
			onClick: onRequestClose,
		}),
		children
	);
}

function Button({
	children,
	onClick,
	disabled,
	variant,
	isBusy,
	accessibleWhenDisabled,
	...rest
}) {
	return h(
		'button',
		{
			type: 'button',
			onClick: disabled ? undefined : onClick,
			disabled: disabled && !accessibleWhenDisabled ? true : undefined,
			'aria-disabled': disabled ? 'true' : undefined,
			'aria-pressed': rest['aria-pressed'],
			'data-variant': variant,
			'aria-busy': isBusy ? 'true' : undefined,
		},
		children
	);
}

function Notice({ status, children, onRemove }) {
	return h(
		'div',
		{ className: `notice notice-${status}`, role: 'status' },
		children,
		onRemove
			? h('button', { type: 'button', onClick: onRemove }, 'Dismiss')
			: null
	);
}

function Spinner() {
	return h('span', { className: 'spinner' });
}

function TextControl({
	label,
	value,
	onChange,
	help,
	disabled,
	placeholder,
	...rest
}) {
	const id = `text-${label}`;
	return h(
		'div',
		null,
		h('label', { htmlFor: id }, label),
		h('input', {
			id,
			type: 'text',
			value,
			disabled,
			placeholder,
			'aria-invalid': rest['aria-invalid'],
			onChange: (event) => onChange(event.target.value),
		}),
		help ? h('div', { className: 'help' }, help) : null
	);
}

function SelectControl({ label, value, onChange, disabled, help, children }) {
	const id = `select-${label}`;
	return h(
		'div',
		null,
		h('label', { htmlFor: id }, label),
		h(
			'select',
			{
				id,
				value,
				disabled,
				onChange: (event) => onChange(event.target.value),
			},
			children
		),
		help ? h('div', { className: 'help' }, help) : null
	);
}

function CheckboxControl({ label, checked, onChange, disabled }) {
	const id = `check-${label}`;
	return h(
		'div',
		null,
		h('input', {
			id,
			type: 'checkbox',
			checked,
			disabled,
			onChange: (event) => onChange(event.target.checked),
		}),
		h('label', { htmlFor: id }, label)
	);
}

function ColorIndicator({ colorValue }) {
	return h('span', {
		className: 'color-indicator',
		'data-color': colorValue || '',
		style: colorValue ? { background: colorValue } : undefined,
	});
}

/**
 * The words of `@wordpress/i18n`, untranslated, with `%s` and `%1$s` filled in.
 *
 * @param {string}    format The text.
 * @param {...string} args   The values.
 * @return {string} The text with the values in.
 */
function sprintf(format, ...args) {
	let next = 0;
	return format.replace(/%(?:(\d+)\$)?s/g, (match, position) =>
		position ? args[position - 1] : args[next++]
	);
}

/**
 * `_n` of `@wordpress/i18n`, untranslated: the singular for 1, else the plural.
 *
 * @param {string} single The text for one.
 * @param {string} plural The text for any other number.
 * @param {number} number The number.
 * @return {string} The text.
 */
function _n(single, plural, number) {
	return number === 1 ? single : plural;
}

module.exports = {
	components: {
		Modal,
		Button,
		Notice,
		Spinner,
		TextControl,
		SelectControl,
		CheckboxControl,
		ColorIndicator,
	},
	i18n: { __: (text) => text, _n, sprintf },
};

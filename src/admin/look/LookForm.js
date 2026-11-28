/**
 * ARkid Catalogue Link — the fields of the look dialog: the colours to show, the
 * two background colours and the environment.
 *
 * Shows what `look-state.js` decides. A field that the viewer's design fixes, or
 * that the API key may not change, is shown and cannot be changed.
 */

/**
 * External dependencies
 */
import {
	CheckboxControl,
	ColorIndicator,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { safeColor } from '../color-dots';
import {
	groupEnvironments,
	invalidColors,
	isUnoffered,
	normalizeColor,
} from './look-state';

function FieldError({ children }) {
	return children ? (
		<span className="arkid-catalogue-link__look-error">{children}</span>
	) : null;
}

function BackgroundColor({
	label,
	value,
	invalid,
	disabled,
	fixed,
	error,
	onChange,
}) {
	const shown = normalizeColor(value);
	let help = null;
	if (invalid) {
		help = (
			<FieldError>
				{__(
					'Enter a colour as #rrggbb or #rgb.',
					'arkid-catalogue-link'
				)}
			</FieldError>
		);
	} else if (error) {
		help = <FieldError>{error}</FieldError>;
	} else if (fixed) {
		help = __('Set by the design of the viewer.', 'arkid-catalogue-link');
	}

	return (
		<div className="arkid-catalogue-link__look-color">
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={label}
				value={value}
				placeholder="#rrggbb"
				onChange={onChange}
				disabled={disabled}
				help={help}
				aria-invalid={invalid || Boolean(error) ? 'true' : undefined}
				autoComplete="off"
				spellCheck={false}
			/>
			<ColorIndicator colorValue={shown || undefined} />
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.form               The values: `colors`, `colorA`, `colorB`, `environment`.
 * @param {Object}   props.initial            What the form started with.
 * @param {Object}   props.embed              The viewer: what it allows.
 * @param {Array}    props.environments       The environments ARkid offers.
 * @param {boolean}  props.environmentsFailed Whether they could not be read.
 * @param {Object}   props.errors             What the server said is wrong, by field.
 * @param {boolean}  props.disabled           Shows the look without letting it be changed.
 * @param {Function} props.onToggleColor      `(variantId)` A colour was switched.
 * @param {Function} props.onChange           `(changes)` Another field changed.
 */
export function LookForm({
	form,
	initial,
	embed,
	environments,
	environmentsFailed,
	errors,
	disabled,
	onToggleColor,
	onChange,
}) {
	const wrong = invalidColors(initial, form);
	const colorsLocked = disabled || embed.colors_editable === false;
	const environmentLocked =
		disabled || embed.environment_editable === false || environmentsFailed;
	const fixed = __(
		'Set by the design of the viewer.',
		'arkid-catalogue-link'
	);

	let environmentHelp = null;
	if (errors.environment) {
		environmentHelp = <FieldError>{errors.environment}</FieldError>;
	} else if (embed.environment_editable === false) {
		environmentHelp = fixed;
	} else if (environmentsFailed) {
		environmentHelp = __(
			'The environments could not be loaded, so the environment cannot be changed now.',
			'arkid-catalogue-link'
		);
	}

	return (
		<div className="arkid-catalogue-link__look-fields">
			<fieldset className="arkid-catalogue-link__look-colors">
				<legend>{__('Colours to show', 'arkid-catalogue-link')}</legend>
				<ul>
					{form.colors.map((color) => (
						<li key={color.variant_id}>
							<CheckboxControl
								__nextHasNoMarginBottom
								label={color.name}
								checked={color.enabled}
								disabled={disabled}
								onChange={() => onToggleColor(color.variant_id)}
							/>
							<ColorIndicator
								colorValue={safeColor(color.rgb) || undefined}
							/>
						</li>
					))}
				</ul>
				{errors.variants ? (
					<p>
						<FieldError>{errors.variants}</FieldError>
					</p>
				) : (
					<p className="description">
						{__(
							'A viewer has to show at least one colour.',
							'arkid-catalogue-link'
						)}
					</p>
				)}
			</fieldset>

			<div className="arkid-catalogue-link__look-pair">
				<BackgroundColor
					label={__('Background colour A', 'arkid-catalogue-link')}
					value={form.colorA}
					invalid={wrong.colorA}
					disabled={colorsLocked}
					fixed={embed.colors_editable === false}
					error={errors.color_a}
					onChange={(value) => onChange({ colorA: value })}
				/>
				<BackgroundColor
					label={__('Background colour B', 'arkid-catalogue-link')}
					value={form.colorB}
					invalid={wrong.colorB}
					disabled={colorsLocked}
					fixed={embed.colors_editable === false}
					error={errors.color_b}
					onChange={(value) => onChange({ colorB: value })}
				/>
			</div>

			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={__('Environment', 'arkid-catalogue-link')}
				value={form.environment}
				onChange={(value) => onChange({ environment: value })}
				disabled={environmentLocked}
				help={environmentHelp}
			>
				{/* An environment that ARkid no longer lists, kept as it is. */}
				{isUnoffered(environments, form.environment) ? (
					<option value={form.environment}>{form.environment}</option>
				) : null}
				{groupEnvironments(environments).map(([group, items]) => (
					<optgroup key={group} label={group}>
						{items.map((item) => (
							<option
								key={item.environment}
								value={item.environment}
							>
								{item.name}
							</option>
						))}
					</optgroup>
				))}
			</SelectControl>
		</div>
	);
}

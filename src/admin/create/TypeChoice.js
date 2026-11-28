/**
 * ARkid Catalogue Link — the choice of what a new viewer shows.
 *
 * One card for each type, with the number of models of it the account can use. A
 * type with no models cannot be chosen. A group of radio buttons, so that the
 * arrow keys move between the cards and a screen reader says which of them is
 * chosen and that there are three.
 */

/**
 * External dependencies
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { TYPES } from './create-state';

/**
 * The words of each type. A function, because the words are translated when the
 * card is drawn.
 *
 * @return {Object<string, {title: string, description: string}>} The words by type.
 */
export function typeWords() {
	return {
		pdp: {
			title: __('Product', 'arkid-catalogue-link'),
			description: __(
				'The regular 3D and AR viewer for one product, with its colours.',
				'arkid-catalogue-link'
			),
		},
		exp: {
			title: __('Experience', 'arkid-catalogue-link'),
			description: __(
				'A branded experience that follows the brand guidelines.',
				'arkid-catalogue-link'
			),
		},
		asm: {
			title: __('Assembly', 'arkid-catalogue-link'),
			description: __(
				'Step-by-step assembly instructions in 3D.',
				'arkid-catalogue-link'
			),
		},
	};
}

/**
 * @param {Object}   props
 * @param {Object}   props.counts   The number of models of each type.
 * @param {string}   props.value    The type that is chosen.
 * @param {Function} props.onChange `(type)` Another type was chosen.
 */
export function TypeChoice({ counts, value, onChange }) {
	const words = typeWords();

	return (
		<fieldset className="arkid-catalogue-link__types">
			<legend>{__('Type of viewer', 'arkid-catalogue-link')}</legend>
			<div className="arkid-catalogue-link__type-cards">
				{TYPES.map((type) => (
					<label
						key={type}
						htmlFor={`arkid-catalogue-link-type-${type}`}
						className="arkid-catalogue-link__type-option"
					>
						<input
							id={`arkid-catalogue-link-type-${type}`}
							type="radio"
							name="arkid-catalogue-link-type"
							value={type}
							checked={type === value}
							disabled={counts[type] === 0}
							onChange={() => onChange(type)}
						/>
						<span className="arkid-catalogue-link__type-title">
							{words[type].title}
						</span>
						<span className="arkid-catalogue-link__type-description">
							{words[type].description}
						</span>
						<span className="arkid-catalogue-link__type-count">
							{sprintf(
								/* translators: %s: how many models of a type the account can make viewers of */
								_n(
									'%s model available',
									'%s models available',
									counts[type],
									'arkid-catalogue-link'
								),
								counts[type]
							)}
						</span>
					</label>
				))}
			</div>
		</fieldset>
	);
}

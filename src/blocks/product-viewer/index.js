/**
 * ARkid Catalogue Link — product viewer block (editor).
 *
 * The block shows the viewer linked to the product on display, so there is
 * nothing to pick: the editor offers how it appears (the viewer, a button that
 * opens it, or a button that scrolls to the next one on the page), the button's
 * text, and the colour, typography, spacing, border and alignment settings of
 * WordPress's own block supports. The page is produced by the PHP
 * `render_callback`. What the editor draws is a static placeholder: a template
 * has no product, and the editor must not load a viewer from ARkid.
 */

/**
 * External dependencies
 */
import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	Path,
	Placeholder,
	SelectControl,
	SVG,
	TextControl,
} from '@wordpress/components';

/**
 * Internal dependencies
 */
import metadata from './block.json';
import {
	MODE_BUTTON,
	MODE_INLINE,
	MODE_SCROLL,
	buttonClassName,
	buttonLabel,
	readConfig,
	sanitizeMode,
	wrapperClassName,
} from './preview';
import './editor.scss';

const cube = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M12 2 3 7v10l9 5 9-5V7l-9-5zm0 2.3 5.9 3.3L12 10.9 6.1 7.6 12 4.3zM5 9.3l6 3.3v6.6l-6-3.3V9.3zm8 9.9v-6.6l6-3.3v6.6l-6 3.3z" />
	</SVG>
);

function ProductViewerEdit({ attributes, setAttributes }) {
	const mode = sanitizeMode(attributes.mode);
	const config = readConfig(window);
	const blockProps = useBlockProps();

	const controls = (
		<InspectorControls>
			<PanelBody title={__('Viewer', 'arkid-catalogue-link')} initialOpen>
				<SelectControl
					__next40pxDefaultSize
					label={__('Show as', 'arkid-catalogue-link')}
					value={mode}
					options={[
						{
							value: MODE_INLINE,
							label: __(
								'The viewer, on the page',
								'arkid-catalogue-link'
							),
						},
						{
							value: MODE_BUTTON,
							label: __(
								'A button that opens the viewer',
								'arkid-catalogue-link'
							),
						},
						{
							value: MODE_SCROLL,
							label: __(
								'A button that scrolls to the next viewer',
								'arkid-catalogue-link'
							),
						},
					]}
					help={
						mode === MODE_SCROLL
							? __(
									'The button is shown only when there is another viewer on the page to scroll to.',
									'arkid-catalogue-link'
								)
							: __(
									'The viewer of the product that the page is about. A product without a viewer shows nothing.',
									'arkid-catalogue-link'
								)
					}
					onChange={(value) => setAttributes({ mode: value })}
				/>
				{mode !== MODE_INLINE && (
					<TextControl
						__next40pxDefaultSize
						label={__('Button text', 'arkid-catalogue-link')}
						value={attributes.buttonText}
						help={__(
							'Leave empty to use the button text of the settings.',
							'arkid-catalogue-link'
						)}
						onChange={(value) =>
							setAttributes({ buttonText: value })
						}
					/>
				)}
			</PanelBody>
		</InspectorControls>
	);

	if (mode === MODE_INLINE) {
		return (
			<>
				{controls}
				<div {...blockProps}>
					<Placeholder
						className="arkid-catalogue-link__placeholder"
						icon={cube}
						label={__(
							'ARkid product viewer',
							'arkid-catalogue-link'
						)}
						instructions={__(
							'The 3D / AR viewer of the product is shown here on the page. A product without a viewer shows nothing.',
							'arkid-catalogue-link'
						)}
					/>
				</div>
			</>
		);
	}

	// The block's supports put their classes and styles on the wrapper; the button
	// on the page is the block's root, so here it gets the ones that style it.
	const { style, className } = blockProps;
	const label = buttonLabel(
		attributes.buttonText,
		config.buttonText,
		__('See in 3D & AR', 'arkid-catalogue-link')
	);

	return (
		<>
			{controls}
			<div
				{...blockProps}
				className={wrapperClassName(className)}
				style={undefined}
			>
				<button
					type="button"
					className={buttonClassName(config.buttonStyle, className)}
					style={style}
				>
					<span
						className="arkid-catalogue-link__brand-icon"
						aria-hidden="true"
					>
						{cube}
					</span>
					<span className="arkid-catalogue-link__trigger-label">
						{label}
					</span>
				</button>
			</div>
		</>
	);
}

registerBlockType(metadata.name, {
	icon: cube,
	edit: ProductViewerEdit,
	save: () => null,
});

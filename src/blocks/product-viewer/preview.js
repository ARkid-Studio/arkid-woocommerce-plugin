/**
 * What the editor's placeholder needs to look like the page, kept apart from the
 * block's React code so that it can be tested without WordPress.
 */

export const MODE_INLINE = 'inline';
export const MODE_BUTTON = 'button';
export const MODE_SCROLL = 'scroll';

/** The classes that make the button the theme's own, as `IframeFactory` adds them. */
const THEME_BUTTON_CLASSES = 'button alt wp-element-button';

/**
 * Whether a mode is one of the block's three; anything else is the viewer itself,
 * as it is on the server.
 *
 * @param {*} mode The `mode` attribute.
 * @return {string} A mode.
 */
export function sanitizeMode(mode) {
	return [MODE_INLINE, MODE_BUTTON, MODE_SCROLL].includes(mode)
		? mode
		: MODE_INLINE;
}

/**
 * The site's button text and style, which the server hands to the editor in
 * `window.arkidCatalogueLinkProductViewer`; the defaults if it did not.
 *
 * @param {Object} win The window.
 * @return {{buttonText: string, buttonStyle: string}} The two settings.
 */
export function readConfig(win) {
	const config = (win && win.arkidCatalogueLinkProductViewer) || {};

	return {
		buttonText:
			typeof config.buttonText === 'string' ? config.buttonText : '',
		buttonStyle: config.buttonStyle === 'theme' ? 'theme' : 'outline',
	};
}

/**
 * The text of the placeholder button: the block's own, else the one of the
 * settings, else the plugin's default.
 *
 * @param {string} blockText   The `buttonText` attribute.
 * @param {string} siteText    The text in the settings.
 * @param {string} defaultText The plugin's own default, translated.
 * @return {string} The text.
 */
export function buttonLabel(blockText, siteText, defaultText) {
	return (
		[blockText, siteText]
			.map((text) => (text || '').trim())
			.find(Boolean) || defaultText
	);
}

/**
 * The classes of the placeholder button: those the storefront button has, and, of
 * what the block's supports put on its wrapper, the colour and font size ones,
 * since in the editor the wrapper is a `div` and the button sits inside it.
 *
 * @param {string} buttonStyle    `outline` or `theme`.
 * @param {string} wrapperClasses The classes `useBlockProps` returned.
 * @return {string} The classes of the button.
 */
export function buttonClassName(buttonStyle, wrapperClasses = '') {
	const fromSupports = wrapperClasses
		.split(/\s+/)
		.filter((name) => name.startsWith('has-'));

	return [
		'arkid-catalogue-link__trigger',
		'arkid-catalogue-link__trigger--standalone',
		...(buttonStyle === 'theme' ? [THEME_BUTTON_CLASSES] : []),
		...fromSupports,
	].join(' ');
}

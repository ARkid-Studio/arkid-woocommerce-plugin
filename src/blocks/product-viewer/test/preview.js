/**
 * Internal dependencies
 */
import {
	buttonClassName,
	buttonLabel,
	readConfig,
	sanitizeMode,
	wrapperClassName,
} from '../preview';

describe('product viewer block, editor preview', () => {
	describe('sanitizeMode', () => {
		it.each([['inline'], ['button'], ['scroll']])('keeps %s', (mode) => {
			expect(sanitizeMode(mode)).toBe(mode);
		});

		it.each([[undefined], [''], ['modal'], [3], [null]])(
			'turns %p into the viewer itself, as the server does',
			(mode) => {
				expect(sanitizeMode(mode)).toBe('inline');
			}
		);
	});

	describe('readConfig', () => {
		it('reads what the server handed over', () => {
			expect(
				readConfig({
					arkidCatalogueLinkProductViewer: {
						buttonText: 'Show me',
						buttonStyle: 'theme',
					},
				})
			).toEqual({ buttonText: 'Show me', buttonStyle: 'theme' });
		});

		it('falls back to the plugin defaults without it', () => {
			expect(readConfig({})).toEqual({
				buttonText: '',
				buttonStyle: 'outline',
			});
			expect(readConfig(undefined)).toEqual({
				buttonText: '',
				buttonStyle: 'outline',
			});
		});

		it('does not take a style it does not know', () => {
			expect(
				readConfig({
					arkidCatalogueLinkProductViewer: { buttonStyle: 'neon' },
				}).buttonStyle
			).toBe('outline');
		});
	});

	describe('buttonLabel', () => {
		it('prefers the block, then the settings, then the default', () => {
			expect(buttonLabel('Own', 'Site', 'Default')).toBe('Own');
			expect(buttonLabel('', 'Site', 'Default')).toBe('Site');
			expect(buttonLabel('  ', '  ', 'Default')).toBe('Default');
		});
	});

	describe('buttonClassName', () => {
		it('is the storefront button, with the outline look', () => {
			expect(buttonClassName('outline')).toBe(
				'arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone'
			);
		});

		it('is the theme button when the settings say so', () => {
			expect(buttonClassName('theme')).toBe(
				'arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone button alt wp-element-button'
			);
		});

		it('takes the colour and size classes of the wrapper, and nothing of the editor', () => {
			const classes = buttonClassName(
				'outline',
				'wp-block-arkid-catalogue-link-product-viewer block-editor-block-list__block is-selected aligncenter has-background has-large-font-size'
			);

			expect(classes).toContain('has-background');
			expect(classes).toContain('has-large-font-size');
			expect(classes).not.toContain('is-selected');
			expect(classes).not.toContain('aligncenter');
			expect(classes).not.toContain('block-editor');
		});
	});

	describe('wrapperClassName', () => {
		it('keeps the editor and the alignment, and leaves the colours to the button', () => {
			expect(
				wrapperClassName(
					'block-editor-block-list__block wp-block is-selected has-vivid-red-background-color has-background aligncenter wp-block-arkid-catalogue-link-product-viewer'
				)
			).toBe(
				'block-editor-block-list__block wp-block is-selected aligncenter wp-block-arkid-catalogue-link-product-viewer'
			);
		});

		it('is empty for no classes', () => {
			expect(wrapperClassName()).toBe('');
		});
	});
});

/**
 * Internal dependencies
 */
import { VIEWER_SANDBOX, viewerSandbox } from '../viewer-sandbox';

const TOKENS = [
	'allow-same-origin',
	'allow-scripts',
	'allow-top-navigation-by-user-activation',
	'allow-downloads',
	'allow-popups',
	'allow-popups-to-escape-sandbox',
];

describe('VIEWER_SANDBOX', () => {
	it('is the six tokens of ARkid, in order, with no form', () => {
		expect(VIEWER_SANDBOX.split(' ')).toEqual(TOKENS);
		expect(VIEWER_SANDBOX).not.toContain('allow-forms');
	});
});

describe('viewerSandbox', () => {
	it.each([
		['nothing', undefined],
		['null', null],
		['an empty value', ''],
		['white space', ' \t\n '],
		['a value that is not text', ['allow-scripts']],
	])('is the six tokens for %s', (_label, requested) => {
		expect(viewerSandbox(requested)).toBe(VIEWER_SANDBOX);
	});

	it('keeps what a host narrows to, in the order of the six', () => {
		expect(viewerSandbox('allow-scripts')).toBe('allow-scripts');
		expect(viewerSandbox('allow-popups allow-scripts')).toBe(
			'allow-scripts allow-popups'
		);
		expect(viewerSandbox(VIEWER_SANDBOX)).toBe(VIEWER_SANDBOX);
	});

	it('reads the value as the browser does: any white space, any case', () => {
		expect(viewerSandbox('  ALLOW-SCRIPTS\tallow-Downloads\n')).toBe(
			'allow-scripts allow-downloads'
		);
	});

	it('names a token once, however often it is asked for', () => {
		expect(viewerSandbox('allow-scripts allow-scripts')).toBe(
			'allow-scripts'
		);
	});

	it.each([
		'allow-forms',
		'allow-top-navigation',
		'allow-top-navigation-to-custom-protocols',
		'allow-modals',
		'allow-orientation-lock',
		'allow-pointer-lock',
		'allow-presentation',
		'allow-storage-access-by-user-activation',
		'allow-downloads-without-user-activation',
		'allow-same-origin-or-not',
		'ALLOW',
	])('drops %s, which is not one of the six', (token) => {
		expect(viewerSandbox(`allow-scripts ${token}`)).toBe('allow-scripts');
		expect(viewerSandbox(token)).toBe('');
	});

	it('never returns a token that the six do not have', () => {
		const everything =
			'allow-forms allow-modals allow-top-navigation allow-same-origin allow-scripts allow-popups';

		expect(
			viewerSandbox(everything)
				.split(' ')
				.every((token) => TOKENS.includes(token))
		).toBe(true);
	});
});

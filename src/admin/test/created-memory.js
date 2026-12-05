/**
 * Internal dependencies
 */
import {
	MAX_AGE,
	forgetCreated,
	forgetIfLinked,
	recallCreated,
	rememberCreated,
} from '../created-memory';

beforeEach(() => {
	window.sessionStorage.clear();
	delete window.arkidCatalogueLinkAdmin;
});

afterAll(() => {
	delete window.arkidCatalogueLinkAdmin;
});

describe('the viewers that were created and not yet linked', () => {
	it('remembers one for a product and gives it back', () => {
		rememberCreated(12, 'viewer-a');

		expect(recallCreated(12)).toBe('viewer-a');
		expect(recallCreated('12')).toBe('viewer-a');
		expect(recallCreated(13)).toBe('');
	});

	it('keeps the products of two sites that share an origin apart', () => {
		// A network in sub-folders: one origin, one sessionStorage, and a product 12 on each site.
		window.arkidCatalogueLinkAdmin = {
			restUrl:
				'https://shop.test/one/wp-json/arkid-catalogue-link/v1/embeds',
		};
		rememberCreated(12, 'viewer-of-one');

		window.arkidCatalogueLinkAdmin = {
			restUrl:
				'https://shop.test/two/wp-json/arkid-catalogue-link/v1/embeds',
		};
		expect(recallCreated(12)).toBe('');
		rememberCreated(12, 'viewer-of-two');
		forgetCreated(12);
		expect(recallCreated(12)).toBe('');

		window.arkidCatalogueLinkAdmin = {
			restUrl:
				'https://shop.test/one/wp-json/arkid-catalogue-link/v1/embeds',
		};
		expect(recallCreated(12)).toBe('viewer-of-one');
		forgetIfLinked(12, 'VIEWER-OF-ONE');
		expect(recallCreated(12)).toBe('');
	});

	it('keeps one for each product', () => {
		rememberCreated(12, 'viewer-a');
		rememberCreated(13, 'viewer-b');
		rememberCreated(12, 'viewer-c');

		expect(recallCreated(12)).toBe('viewer-c');
		expect(recallCreated(13)).toBe('viewer-b');
	});

	it('forgets one, and only that one', () => {
		rememberCreated(12, 'viewer-a');
		rememberCreated(13, 'viewer-b');

		forgetCreated(12);

		expect(recallCreated(12)).toBe('');
		expect(recallCreated(13)).toBe('viewer-b');
	});

	it('leaves nothing behind when the last one is forgotten', () => {
		rememberCreated(12, 'viewer-a');
		forgetCreated(12);

		expect(window.sessionStorage.length).toBe(0);
	});

	it('does not offer a viewer created more than a day ago', () => {
		const then = Date.now();
		rememberCreated(12, 'viewer-a', then);

		expect(recallCreated(12, then + MAX_AGE)).toBe('viewer-a');
		expect(recallCreated(12, then + MAX_AGE + 1)).toBe('');
	});

	it("forgets a product's viewer once the product has it, whatever the case of the id", () => {
		rememberCreated(12, 'ABC-def');

		forgetIfLinked(12, 'someone-else');
		expect(recallCreated(12)).toBe('ABC-def');
		forgetIfLinked(12, '');
		expect(recallCreated(12)).toBe('ABC-def');

		forgetIfLinked(12, 'abc-DEF');
		expect(recallCreated(12)).toBe('');
	});

	it('remembers nothing without a product or a viewer', () => {
		rememberCreated(0, 'viewer-a');
		rememberCreated(12, '');

		expect(window.sessionStorage.length).toBe(0);
	});

	it('survives what is in storage that it did not write', () => {
		window.sessionStorage.setItem('arkid-catalogue-link:created', '[1,2]');
		expect(recallCreated(12)).toBe('');

		window.sessionStorage.setItem(
			'arkid-catalogue-link:created',
			'{not json'
		);
		expect(recallCreated(12)).toBe('');
		expect(() => rememberCreated(12, 'viewer-a')).not.toThrow();
		expect(recallCreated(12)).toBe('viewer-a');

		window.sessionStorage.setItem(
			'arkid-catalogue-link:created',
			JSON.stringify({ 12: { embedId: 5, at: 'x' } })
		);
		expect(recallCreated(12)).toBe('');
	});

	it('works as if nothing had been written where storage is refused', () => {
		const original = Object.getOwnPropertyDescriptor(
			window,
			'sessionStorage'
		);
		Object.defineProperty(window, 'sessionStorage', {
			configurable: true,
			get() {
				throw new Error('SecurityError');
			},
		});

		try {
			expect(() => rememberCreated(12, 'viewer-a')).not.toThrow();
			expect(recallCreated(12)).toBe('');
			expect(() => forgetCreated(12)).not.toThrow();
		} finally {
			Object.defineProperty(window, 'sessionStorage', original);
		}
	});

	it('survives a store that is full', () => {
		const spy = jest
			.spyOn(window.Storage.prototype, 'setItem')
			.mockImplementation(() => {
				throw new Error('QuotaExceededError');
			});

		try {
			expect(() => rememberCreated(12, 'viewer-a')).not.toThrow();
		} finally {
			spy.mockRestore();
		}
	});
});

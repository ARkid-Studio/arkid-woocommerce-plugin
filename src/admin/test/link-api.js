/**
 * Internal dependencies
 */
import { linkProduct, restoreProduct, unlinkProduct } from '../link-api';

function answer(status, body) {
	return {
		ok: status >= 200 && status < 300,
		json: () =>
			body === undefined
				? Promise.reject(new SyntaxError('not json'))
				: Promise.resolve(body),
	};
}

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = {
		productsUrl: 'https://shop.test/wp-json/arkid-catalogue-link/v1/products',
		nonce: 'abc123',
	};
	window.fetch = jest.fn();
});

afterEach(() => {
	delete window.fetch;
	delete window.arkidCatalogueLinkAdmin;
});

describe('linkProduct', () => {
	it('POSTs the viewer as JSON with the REST nonce', async () => {
		window.fetch.mockResolvedValue(answer(200, { linked: true }));

		const result = await linkProduct(12, 'viewer-a');

		expect(result).toEqual({ ok: true, data: { linked: true } });
		const [url, init] = window.fetch.mock.calls[0];
		expect(url).toBe(
			'https://shop.test/wp-json/arkid-catalogue-link/v1/products/12/link'
		);
		expect(init.method).toBe('POST');
		expect(init.credentials).toBe('same-origin');
		expect(init.headers['X-WP-Nonce']).toBe('abc123');
		expect(init.headers['Content-Type']).toBe('application/json');
		expect(JSON.parse(init.body)).toEqual({ embed_id: 'viewer-a' });
	});

	it('sends the position only when it is given, an empty one included', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await linkProduct(12, 'a', 'above_product');
		await linkProduct(12, 'a', '');

		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			embed_id: 'a',
			position: 'above_product',
		});
		expect(JSON.parse(window.fetch.mock.calls[1][1].body)).toEqual({
			embed_id: 'a',
			position: '',
		});
	});

	it('gives the message of a refusal', async () => {
		window.fetch.mockResolvedValue(
			answer(403, { code: 'forbidden', message: 'Not for you.' })
		);

		await expect(linkProduct(12, 'a')).resolves.toEqual({
			ok: false,
			message: 'Not for you.',
		});
	});

	it('has no message for an answer that is not JSON, or for a failed request', async () => {
		window.fetch.mockResolvedValue(answer(502, undefined));
		await expect(linkProduct(12, 'a')).resolves.toEqual({ ok: false, message: '' });

		window.fetch.mockRejectedValue(new TypeError('offline'));
		await expect(linkProduct(12, 'a')).resolves.toEqual({ ok: false, message: '' });
	});

	it('does not take an answer that is not an object as a success', async () => {
		window.fetch.mockResolvedValue(answer(200, null));

		await expect(linkProduct(12, 'a')).resolves.toEqual({ ok: false, message: '' });
	});

	it('sends nothing without the routes', async () => {
		window.arkidCatalogueLinkAdmin = {};

		await expect(linkProduct(12, 'a')).resolves.toEqual({ ok: false, message: '' });
		expect(window.fetch).not.toHaveBeenCalled();
	});
});

describe('unlinkProduct', () => {
	it('POSTs to the unlink route', async () => {
		window.fetch.mockResolvedValue(answer(200, { linked: false }));

		const result = await unlinkProduct(7);

		expect(result.ok).toBe(true);
		const [url, init] = window.fetch.mock.calls[0];
		expect(url).toMatch(/\/products\/7\/unlink$/);
		expect(init.method).toBe('POST');
		expect(JSON.parse(init.body)).toEqual({});
	});

	it('can carry a position', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await unlinkProduct(7, 'button_only');

		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			position: 'button_only',
		});
	});
});

describe('restoreProduct', () => {
	it('links the viewer the product had, with its position', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await restoreProduct(12, { embed_id: 'old', position: 'above_product' });

		expect(window.fetch.mock.calls[0][0]).toMatch(/\/12\/link$/);
		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			embed_id: 'old',
			position: 'above_product',
		});
	});

	it('unlinks when the product had no viewer', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await restoreProduct(12, { embed_id: '', position: '' });

		expect(window.fetch.mock.calls[0][0]).toMatch(/\/12\/unlink$/);
		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			position: '',
		});
	});

	it('leaves the position out when the answer had none', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await restoreProduct(12, { embed_id: 'old' });

		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			embed_id: 'old',
		});
	});
});

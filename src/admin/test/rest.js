/**
 * Internal dependencies
 */
import { request } from '../rest';

function answer(status, body) {
	return {
		ok: status >= 200 && status < 300,
		status,
		json: () =>
			body === undefined
				? Promise.reject(new SyntaxError('not json'))
				: Promise.resolve(body),
		text: () => Promise.resolve(body === undefined ? '' : String(body)),
	};
}

const URL = 'https://shop.test/wp-json/arkid-catalogue-link/v1/embeds/abc';

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = {
		nonce: 'abc1234567',
		nonceUrl: 'https://shop.test/wp-admin/admin-ajax.php?action=rest-nonce',
	};
	window.fetch = jest.fn();
});

afterEach(() => {
	delete window.fetch;
	delete window.arkidCatalogueLinkAdmin;
});

describe('request', () => {
	it('sends the nonce, the cookie and the JSON body', async () => {
		window.fetch.mockResolvedValue(answer(200, { embed_id: 'abc' }));

		const result = await request(URL, {
			method: 'POST',
			body: { variants: ['a'] },
		});

		expect(result).toEqual({
			ok: true,
			status: 200,
			data: { embed_id: 'abc' },
		});
		const [url, init] = window.fetch.mock.calls[0];
		expect(url).toBe(URL);
		expect(init.method).toBe('POST');
		expect(init.credentials).toBe('same-origin');
		expect(init.headers['X-WP-Nonce']).toBe('abc1234567');
		expect(init.headers['Content-Type']).toBe('application/json');
		expect(JSON.parse(init.body)).toEqual({ variants: ['a'] });
		expect(init.keepalive).toBeUndefined();
	});

	it('is a GET without a body or a content type by default', async () => {
		window.fetch.mockResolvedValue(answer(200, []));

		await request(URL);

		const [, init] = window.fetch.mock.calls[0];
		expect(init.method).toBe('GET');
		expect(init.body).toBeUndefined();
		expect(init.headers['Content-Type']).toBeUndefined();
	});

	it('lets a save outlive the page when it is asked to', async () => {
		window.fetch.mockResolvedValue(answer(200, {}));

		await request(URL, { method: 'POST', body: {}, keepalive: true });

		expect(window.fetch.mock.calls[0][1].keepalive).toBe(true);
	});

	it('gives the message and the fields of a refusal, as text', async () => {
		window.fetch.mockResolvedValue(
			answer(422, {
				code: 'arkid_catalogue_link_invalid',
				message: 'Set by the <b>design</b>.',
				data: {
					status: 422,
					errors: {
						color_a: 'Set by the <b>design</b>.',
						environment: '',
						variants: 5,
					},
				},
			})
		);

		const result = await request(URL, { method: 'POST', body: {} });

		expect(result).toEqual({
			ok: false,
			status: 422,
			code: 'arkid_catalogue_link_invalid',
			message: 'Set by the <b>design</b>.',
			errors: { color_a: 'Set by the <b>design</b>.' },
		});
	});

	it('has nothing to say for an answer that is not JSON, or for a request that failed', async () => {
		window.fetch.mockResolvedValue(answer(502, undefined));
		await expect(request(URL)).resolves.toEqual({
			ok: false,
			status: 502,
			code: '',
			message: '',
			errors: {},
		});

		window.fetch.mockRejectedValue(new TypeError('offline'));
		await expect(request(URL)).resolves.toEqual({
			ok: false,
			status: 0,
			code: '',
			message: '',
			errors: {},
		});
	});

	it('does not send anything without an address', async () => {
		await expect(request('')).resolves.toMatchObject({
			ok: false,
			status: 0,
		});
		expect(window.fetch).not.toHaveBeenCalled();
	});

	describe('a nonce that has expired', () => {
		const EXPIRED = answer(403, {
			code: 'rest_cookie_invalid_nonce',
			message: 'Cookie check failed',
		});

		it('is renewed and the request is sent once more with the new one', async () => {
			window.fetch
				.mockResolvedValueOnce(EXPIRED)
				.mockResolvedValueOnce(answer(200, 'ff00ff00aa'))
				.mockResolvedValueOnce(answer(200, { ok: 1 }));

			const result = await request(URL, {
				method: 'POST',
				body: { color_a: '#ffffff' },
				keepalive: true,
			});

			expect(result.ok).toBe(true);
			expect(window.fetch).toHaveBeenCalledTimes(3);
			expect(window.fetch.mock.calls[1][0]).toBe(
				'https://shop.test/wp-admin/admin-ajax.php?action=rest-nonce'
			);
			const [, retry] = window.fetch.mock.calls[2];
			expect(retry.headers['X-WP-Nonce']).toBe('ff00ff00aa');
			expect(JSON.parse(retry.body)).toEqual({ color_a: '#ffffff' });
			expect(retry.keepalive).toBe(true);
			expect(window.arkidCatalogueLinkAdmin.nonce).toBe('ff00ff00aa');
		});

		it('is renewed once: a second refusal is the answer', async () => {
			window.fetch
				.mockResolvedValueOnce(EXPIRED)
				.mockResolvedValueOnce(answer(200, 'ff00ff00aa'))
				.mockResolvedValueOnce(EXPIRED);

			const result = await request(URL, { method: 'POST', body: {} });

			expect(result.ok).toBe(false);
			expect(result.code).toBe('rest_cookie_invalid_nonce');
			expect(window.fetch).toHaveBeenCalledTimes(3);
		});

		it('is not trusted to an answer that is not a nonce', async () => {
			window.fetch
				.mockResolvedValueOnce(EXPIRED)
				.mockResolvedValueOnce(answer(200, '<html>log in</html>'));

			const result = await request(URL, { method: 'POST', body: {} });

			expect(result.ok).toBe(false);
			expect(window.fetch).toHaveBeenCalledTimes(2);
			expect(window.arkidCatalogueLinkAdmin.nonce).toBe('abc1234567');
		});

		it('is given up on without an address to renew it from', async () => {
			delete window.arkidCatalogueLinkAdmin.nonceUrl;
			window.fetch.mockResolvedValue(EXPIRED);

			const result = await request(URL, { method: 'POST', body: {} });

			expect(result.ok).toBe(false);
			expect(window.fetch).toHaveBeenCalledTimes(1);
		});

		it('is not what any other 403 means', async () => {
			window.fetch.mockResolvedValue(
				answer(403, { code: 'arkid_catalogue_link_refused' })
			);

			const result = await request(URL, { method: 'POST', body: {} });

			expect(result.status).toBe(403);
			expect(window.fetch).toHaveBeenCalledTimes(1);
		});
	});
});

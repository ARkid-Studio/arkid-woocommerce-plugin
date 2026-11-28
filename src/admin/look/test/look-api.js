/**
 * Internal dependencies
 */
import {
	describeError,
	getEnvironments,
	getViewer,
	saveViewer,
} from '../look-api';

jest.mock('@wordpress/api-fetch', () => jest.fn(), { virtual: true });

// eslint-disable-next-line import/order -- After the mock it reads.
const apiFetch = require('@wordpress/api-fetch');

beforeEach(() => {
	apiFetch.mockReset();
	apiFetch.mockResolvedValue({});
});

describe('the requests', () => {
	it('read a viewer by its id, which cannot leave the path', async () => {
		await getViewer('a/b?c');

		expect(apiFetch).toHaveBeenCalledWith({
			path: 'arkid-catalogue-link/v1/embeds/a%2Fb%3Fc',
		});
	});

	it('read the environments', async () => {
		await getEnvironments();

		expect(apiFetch).toHaveBeenCalledWith({
			path: 'arkid-catalogue-link/v1/environments',
		});
	});

	it('post the changes, since some hosts refuse a PUT', async () => {
		await saveViewer('abc', { color_a: '#000000' });

		expect(apiFetch).toHaveBeenCalledWith({
			path: 'arkid-catalogue-link/v1/embeds/abc',
			method: 'POST',
			data: { color_a: '#000000' },
		});
	});
});

describe('describeError', () => {
	it('gives the message and the fields as text', () => {
		expect(
			describeError({
				code: 'arkid_catalogue_link_invalid',
				message: 'No.',
				data: {
					status: 422,
					errors: { color_a: 'Bad.', environment: '', x: 5 },
				},
			})
		).toEqual({ message: 'No.', errors: { color_a: 'Bad.' } });
	});

	it('copes with anything else a request can reject with', () => {
		expect(describeError(undefined)).toEqual({ message: '', errors: {} });
		expect(describeError(new TypeError('offline'))).toEqual({
			message: 'offline',
			errors: {},
		});
		expect(describeError({ data: { errors: 'x' } })).toEqual({
			message: '',
			errors: {},
		});
	});
});

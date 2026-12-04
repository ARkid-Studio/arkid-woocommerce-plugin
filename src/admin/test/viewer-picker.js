/**
 * Internal dependencies
 */
import {
	alignDropdown,
	buildResult,
	fillBrands,
	loadBrands,
	pickerParams,
	pickerRows,
	viewerDetail,
	viewerTitle,
} from '../viewer-picker';
import vectors from '../../../tests/fixtures/urls/thumbnail-vectors.json';

const EMBED = {
	embed_id: 'abc',
	row_number: 12,
	brand_name: 'Felix',
	product_name: 'Learning Tower',
	image: 'https://cloud.arkid.app/covers/abc.jpg',
	created: '2026-01-05 10:00:00',
	internal_note: 'living room',
	type: 'pdp',
	all_colors: [
		{ variant_id: 'v1', name: 'Copper', rgb: '#b55f39', enabled: true },
		{ variant_id: 'v2', name: 'Graphite', rgb: '#929498', enabled: false },
	],
};

describe('pickerParams', () => {
	it('asks for what was typed, and nothing else by default', () => {
		expect(pickerParams({ term: 'felix' })).toEqual({ search: 'felix' });
		expect(pickerParams()).toEqual({ search: '' });
	});

	it('does not ask for more of a search than the route takes', () => {
		expect(pickerParams({ term: 'a'.repeat(250) }).search).toHaveLength(
			200
		);
	});

	it('adds the brand and the product when there are some', () => {
		expect(
			pickerParams({ term: 'a', brand: 'Felix', productId: '12' })
		).toEqual({ search: 'a', brand: 'Felix', for_product: 12 });
	});

	it.each([[''], [undefined], [null], ['abc'], [0], ['-3'], [NaN]])(
		'leaves a product of %p out',
		(productId) => {
			expect(pickerParams({ productId })).toEqual({ search: '' });
		}
	);
});

describe('pickerRows', () => {
	it('turns the route answer into rows, with the suggested flag', () => {
		expect(
			pickerRows([
				{ value: 'a', label: '#1 - A', embed: { x: 1 }, suggested: true },
				{ value: 'b', label: '#2 - B', embed: null },
			])
		).toEqual([
			{ id: 'a', text: '#1 - A', embed: { x: 1 }, suggested: true },
			{ id: 'b', text: '#2 - B', embed: {}, suggested: false },
		]);
	});

	it('leaves out what is no row, and answers a list for what is no list', () => {
		expect(pickerRows([null, 'x', 3, {}, { value: 'a' }])).toEqual([
			{ id: 'a', text: 'a', embed: {}, suggested: false },
		]);
		expect(pickerRows(null)).toEqual([]);
		expect(pickerRows({ value: 'a' })).toEqual([]);
		expect(pickerRows('nope')).toEqual([]);
	});

	it('is suggested only for true, not for something truthy', () => {
		expect(pickerRows([{ value: 'a', suggested: 'yes' }])[0].suggested).toBe(
			false
		);
	});
});

describe('viewerTitle and viewerDetail', () => {
	it('names a viewer by its number, brand and product', () => {
		expect(viewerTitle(EMBED)).toBe('#12 Felix Learning Tower');
		expect(viewerTitle({ brand_name: '', product_name: 'Tower' })).toBe(
			'Tower'
		);
		expect(viewerTitle({ row_number: 0 })).toBe('');
	});

	it('gives the day it was made and its note', () => {
		expect(viewerDetail(EMBED)).toBe('2026-01-05 · living room');
		expect(viewerDetail({ created: '2026-01-05' })).toBe('2026-01-05');
		expect(viewerDetail({ created: 'yesterday', internal_note: ' n ' })).toBe(
			'n'
		);
		expect(viewerDetail({})).toBe('');
	});
});

describe('buildResult', () => {
	const i18n = {
		suggested: 'Vorgeschlagen',
		colorShown: '%s: sichtbar',
		colorHidden: '%s: versteckt',
	};

	// What the server hands the script as `thumbnailHosts`.
	beforeEach(() => {
		window.arkidCatalogueLinkAdmin = { thumbnailHosts: vectors.hosts };
	});

	afterEach(() => {
		delete window.arkidCatalogueLinkAdmin;
	});

	it('keeps the loading message as it is', () => {
		expect(buildResult({ loading: true, text: 'Searching…' })).toBe(
			'Searching…'
		);
	});

	it('shows plain text for a row without a viewer payload', () => {
		expect(buildResult({ id: 'a', text: 'Plain' })).toBe('Plain');
		expect(buildResult({ id: 'a', text: 'Plain', embed: null })).toBe(
			'Plain'
		);
	});

	it('shows the thumbnail, the name, the detail, the type and the colours', () => {
		const row = buildResult(
			{ id: 'abc', text: 'label', embed: EMBED, suggested: false },
			i18n
		);

		expect(row.className).toBe('arkid-catalogue-link__result');
		const image = row.querySelector('img');
		expect(image.src).toBe('https://cloud.arkid.app/covers/abc.jpg');
		expect(image.alt).toBe('');
		expect(row.querySelector('.arkid-catalogue-link__result-title').textContent).toBe(
			'#12 Felix Learning Tower'
		);
		expect(row.querySelector('.arkid-catalogue-link__result-detail').textContent).toBe(
			'2026-01-05 · living room'
		);
		expect(row.querySelector('.arkid-catalogue-link__type-badge').textContent).toBe(
			'PDP'
		);
		const dots = [...row.querySelectorAll('.arkid-catalogue-link__dot')];
		expect(dots.map((dot) => dot.getAttribute('aria-label'))).toEqual([
			'Copper: sichtbar',
			'Graphite: versteckt',
		]);
		expect(row.textContent).not.toContain('Vorgeschlagen');
	});

	it('says Suggested, in words, for a viewer that matches the product', () => {
		const row = buildResult(
			{ id: 'abc', text: 'label', embed: EMBED, suggested: true },
			i18n
		);

		const badge = row.querySelector('.arkid-catalogue-link__badge--info');
		expect(badge.textContent).toBe('Vorgeschlagen');
		expect(badge.className).toContain('arkid-catalogue-link__badge');
	});

	it('says Suggested in English without a translation', () => {
		const row = buildResult({ embed: EMBED, suggested: true, text: 'x' });

		expect(
			row.querySelector('.arkid-catalogue-link__badge--info').textContent
		).toBe('Suggested');
	});

	it('shows no thumbnail for an address that is not https', () => {
		[
			'http://cloud.arkid.app/a.jpg',
			'javascript:alert(1)',
			'data:image/png;base64,AAAA',
			'//cloud.arkid.app/a.jpg',
			'',
			null,
		].forEach((image) => {
			const row = buildResult({
				embed: { ...EMBED, image },
				text: 'x',
			});

			expect(row.querySelector('img')).toBeNull();
		});
	});

	it('shows no thumbnail from a host that is not ARkid\'s', () => {
		[
			'https://tracker.example/pixel.gif',
			'https://evil.arkid.app/a.jpg',
			'https://notarkid.app/a.jpg',
			'https://arkid.app.evil.com/a.jpg',
			'https://cloud.arkid.app@evil.com/a.jpg',
			'https://cloud.arkid.app./a.jpg',
		].forEach((image) => {
			const row = buildResult({
				embed: { ...EMBED, image },
				text: 'x',
			});

			expect(row.querySelector('img')).toBeNull();
			expect(row.textContent).toContain('#12 Felix Learning Tower');
		});
	});

	it('shows a thumbnail from each of the three hosts', () => {
		vectors.hosts.forEach((host) => {
			const image = `https://${host}/covers/a.jpg`;
			const row = buildResult({ embed: { ...EMBED, image }, text: 'x' });

			expect(row.querySelector('img').src).toBe(image);
		});
	});

	it('shows no thumbnail when the script was not told the hosts', () => {
		delete window.arkidCatalogueLinkAdmin;

		const row = buildResult({ embed: EMBED, text: 'x' });

		expect(row.querySelector('img')).toBeNull();
	});

	it('puts what ARkid sends into the page as text, never as markup', () => {
		const hostile = '<img src=x onerror="window.pwned=1"><b>bold</b>';
		const row = buildResult({
			embed: {
				...EMBED,
				brand_name: hostile,
				product_name: hostile,
				internal_note: hostile,
				type: hostile,
				all_colors: [
					{ variant_id: hostile, name: hostile, rgb: 'red;x:y', enabled: true },
				],
			},
			text: hostile,
			suggested: true,
		});

		// Only the thumbnail is an image: the one in the string stayed text.
		expect(row.querySelectorAll('img')).toHaveLength(1);
		expect(row.querySelector('b')).toBeNull();
		expect(row.textContent).toContain(hostile);
		expect(window.pwned).toBeUndefined();
		const dot = row.querySelector('.arkid-catalogue-link__dot');
		expect(dot.style.getPropertyValue('--arkid-dot')).toBe('');
	});

	it('shows only what the viewer has: no type, no colours, no side', () => {
		const row = buildResult({
			embed: { row_number: 1, brand_name: 'B', product_name: 'P' },
			text: 'x',
		});

		expect(row.querySelector('.arkid-catalogue-link__result-side')).toBeNull();
		expect(row.querySelector('img')).toBeNull();
		expect(row.querySelector('.arkid-catalogue-link__result-detail')).toBeNull();
	});

	it('falls back to the label for a viewer with no name', () => {
		const row = buildResult({ embed: { embed_id: 'x' }, text: 'The label' });

		expect(
			row.querySelector('.arkid-catalogue-link__result-title').textContent
		).toBe('The label');
	});
});

describe('loadBrands', () => {
	function answer(status, body) {
		return {
			ok: status >= 200 && status < 300,
			status,
			json: () =>
				body === undefined
					? Promise.reject(new SyntaxError('not json'))
					: Promise.resolve(body),
			text: () => Promise.resolve(''),
		};
	}

	beforeEach(() => {
		window.arkidCatalogueLinkAdmin = {
			nonce: 'n0nce12345',
			nonceUrl: 'https://x.test/wp-admin/admin-ajax.php?action=rest-nonce',
		};
	});

	afterEach(() => {
		delete window.fetch;
		delete window.arkidCatalogueLinkAdmin;
	});

	it('asks the route with the nonce and returns the names', async () => {
		window.fetch = jest
			.fn()
			.mockResolvedValue(answer(200, ['Acme', '', 3, 'Felix', null]));

		await expect(loadBrands('https://x.test/brands')).resolves.toEqual([
			'Acme',
			'Felix',
		]);
		const [url, init] = window.fetch.mock.calls[0];
		expect(url).toBe('https://x.test/brands');
		expect(init.credentials).toBe('same-origin');
		expect(init.headers['X-WP-Nonce']).toBe('n0nce12345');
	});

	it('asks again with a fresh nonce when the page was left open past its nonce', async () => {
		window.fetch = jest
			.fn()
			.mockResolvedValueOnce(
				answer(403, { code: 'rest_cookie_invalid_nonce' })
			)
			.mockResolvedValueOnce({
				ok: true,
				text: () => Promise.resolve('abcdef0123\n'),
			})
			.mockResolvedValueOnce(answer(200, ['Acme', 'Felix']));

		await expect(loadBrands('https://x.test/brands')).resolves.toEqual([
			'Acme',
			'Felix',
		]);
		expect(window.fetch.mock.calls[2][1].headers['X-WP-Nonce']).toBe(
			'abcdef0123'
		);
	});

	it.each([
		['a refusal', answer(403, ['A'])],
		['an answer that is no list', answer(200, { a: 1 })],
		['an answer that is not JSON', answer(200, undefined)],
	])('gives no brands for %s', async (_name, response) => {
		window.fetch = jest.fn().mockResolvedValue(response);

		await expect(loadBrands('https://x.test/brands')).resolves.toEqual([]);
	});

	it('gives no brands when the request fails', async () => {
		window.fetch = jest.fn().mockRejectedValue(new Error('offline'));

		await expect(loadBrands('https://x.test/brands')).resolves.toEqual([]);
	});

	it('does not ask without a route', async () => {
		window.fetch = jest.fn();

		await expect(loadBrands('')).resolves.toEqual([]);
		expect(window.fetch).not.toHaveBeenCalled();
	});
});

describe('fillBrands', () => {
	function field() {
		document.body.innerHTML = `<p class="arkid-catalogue-link__brand-filter" hidden>
			<select><option value="">All brands</option></select></p>`;
		return document.querySelector('select');
	}

	it('lists the brands after "All brands" and shows the filter', () => {
		const select = field();

		expect(fillBrands(select, ['Acme', 'Felix'])).toBe(true);

		expect([...select.options].map((o) => o.textContent)).toEqual([
			'All brands',
			'Acme',
			'Felix',
		]);
		expect([...select.options].map((o) => o.value)).toEqual(['', 'Acme', 'Felix']);
		expect(select.closest('p').hidden).toBe(false);
	});

	it('keeps the filter hidden for one brand, which would filter nothing', () => {
		const select = field();

		expect(fillBrands(select, ['Acme'])).toBe(false);
		expect(select.closest('p').hidden).toBe(true);
		expect(fillBrands(select, [])).toBe(false);
	});

	it('keeps the brand that is chosen, if it is still one', () => {
		const select = field();
		fillBrands(select, ['Acme', 'Felix']);
		select.value = 'Felix';

		fillBrands(select, ['Acme', 'Felix', 'Zed']);
		expect(select.value).toBe('Felix');
		expect(select.options).toHaveLength(4);

		fillBrands(select, ['Acme', 'Zed']);
		expect(select.value).toBe('');
	});

	it('writes a brand as text', () => {
		const select = field();

		fillBrands(select, ['<b>x</b>', 'Y']);

		expect(select.options[1].textContent).toBe('<b>x</b>');
		expect(select.querySelector('b')).toBeNull();
	});
});

describe('alignDropdown', () => {
	function instance({ fieldBottom, fieldTop = 0, wrapperTop, panelHeight, above }) {
		document.body.innerHTML =
			'<span id="wrapper" style="top: 361px"><div class="select2-dropdown"></div></span><span id="field"></span>';
		const wrapper = document.getElementById('wrapper');
		const panel = wrapper.querySelector('.select2-dropdown');
		const field = document.getElementById('field');
		field.getBoundingClientRect = () => ({
			top: fieldTop,
			bottom: fieldBottom,
		});
		wrapper.getBoundingClientRect = () => ({
			top: wrapperTop + (Number.parseFloat(wrapper.style.top) - 361),
		});
		Object.defineProperty(panel, 'offsetHeight', { value: panelHeight });

		const original = jest.fn();
		return {
			wrapper,
			original,
			select2: {
				dropdown: {
					_positionDropdown: original,
					$dropdownContainer: [wrapper],
					$container: [field],
					$dropdown: { hasClass: () => above },
				},
			},
		};
	}

	it('moves a dropdown that opened far below its field up to it', () => {
		const { select2, wrapper, original } = instance({
			fieldBottom: 361,
			wrapperTop: 596,
			panelHeight: 200,
			above: false,
		});

		alignDropdown(select2);
		select2.dropdown._positionDropdown('a');

		expect(original).toHaveBeenCalledWith('a');
		// 596 is where it is, 361 where it should be: 235 too low.
		expect(wrapper.style.top).toBe('126px');
	});

	it('puts a dropdown that opens upwards over its field', () => {
		const { select2, wrapper } = instance({
			fieldTop: 500,
			fieldBottom: 540,
			wrapperTop: 1000,
			panelHeight: 200,
			above: true,
		});

		alignDropdown(select2);
		select2.dropdown._positionDropdown();

		// It should start 200 above the field's top (300), not at 1000.
		expect(wrapper.style.top).toBe(`${361 + (300 - 1000)}px`);
	});

	it('leaves a dropdown alone that is in the right place already', () => {
		const { select2, wrapper } = instance({
			fieldBottom: 361,
			wrapperTop: 361,
			panelHeight: 200,
			above: false,
		});

		alignDropdown(select2);
		select2.dropdown._positionDropdown();

		expect(wrapper.style.top).toBe('361px');
	});

	it('does nothing with a select that has no such dropdown', () => {
		expect(() => alignDropdown(undefined)).not.toThrow();
		expect(() => alignDropdown({})).not.toThrow();
		expect(() => alignDropdown({ dropdown: {} })).not.toThrow();
	});

	it('does not fail when the dropdown is not on the page yet', () => {
		const original = jest.fn();
		const select2 = { dropdown: { _positionDropdown: original } };

		alignDropdown(select2);

		expect(() => select2.dropdown._positionDropdown()).not.toThrow();
		expect(original).toHaveBeenCalled();
	});
});

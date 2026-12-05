/**
 * Internal dependencies
 */
import {
	isAllowedEmbedUrl,
	isHttpsUrl,
	isThumbnailUrl,
} from '../viewer-url';
import vectors from '../../../tests/fixtures/urls/thumbnail-vectors.json';

const HOSTS = ['catalogue.arkid.app'];

describe('isHttpsUrl', () => {
	it.each([
		['https://catalogue.arkid.app/configure/edit/abc', true],
		['http://catalogue.arkid.app/x', false],
		['javascript:alert(1)', false],
		['data:text/html,<script>alert(1)</script>', false],
		['//catalogue.arkid.app/x', false],
		['/relative', false],
		['', false],
		[null, false],
		[undefined, false],
		[{ toString: () => 'https://catalogue.arkid.app/' }, false],
	])('%p -> %p', (url, expected) => {
		expect(isHttpsUrl(url)).toBe(expected);
	});
});

describe('isAllowedEmbedUrl', () => {
	it.each([
		['https://catalogue.arkid.app/embed/abc?source=woocommerce', true],
		['https://CATALOGUE.arkid.app/embed/abc', true],
		['https://eu.catalogue.arkid.app/embed/abc', true],
		['https://catalogue.arkid.app.evil.example/embed/abc', false],
		['https://evilcatalogue.arkid.app/embed/abc', false],
		['https://evil.example/?u=catalogue.arkid.app', false],
		['https://catalogue.arkid.app@evil.example/embed/abc', false],
		['http://catalogue.arkid.app/embed/abc', false],
		['javascript:alert(1)', false],
		['not a url', false],
		[42, false],
	])('%p -> %p', (url, expected) => {
		expect(isAllowedEmbedUrl(url, HOSTS)).toBe(expected);
	});

	it('fails closed without a list of hosts', () => {
		const url = 'https://catalogue.arkid.app/embed/abc';

		expect(isAllowedEmbedUrl(url, [])).toBe(false);
		expect(isAllowedEmbedUrl(url, undefined)).toBe(false);
		expect(isAllowedEmbedUrl(url, 'catalogue.arkid.app')).toBe(false);
	});

	it('ignores entries of the list that are not host names', () => {
		const url = 'https://catalogue.arkid.app/embed/abc';

		expect(isAllowedEmbedUrl(url, [null, '', 42])).toBe(false);
		expect(isAllowedEmbedUrl(url, [null, '', 'catalogue.arkid.app'])).toBe(
			true
		);
	});

	it('takes the list it is given, not a global', () => {
		window.arkidCatalogueLinkStorefront = { allowedHosts: HOSTS };

		expect(
			isAllowedEmbedUrl('https://viewer.example.com/e/1', [
				'viewer.example.com',
			])
		).toBe(true);
		expect(isAllowedEmbedUrl('https://viewer.example.com/e/1', HOSTS)).toBe(
			false
		);

		delete window.arkidCatalogueLinkStorefront;
	});
});

// The addresses PHP's `Url::thumbnail()` is tested with (`UrlTest`), from one file.
describe('isThumbnailUrl', () => {
	const PICTURE_HOSTS = vectors.hosts;

	it.each(vectors.accepted.map(({ url, why }) => [why, url]))(
		'shows %s',
		(why, url) => {
			expect(isThumbnailUrl(url, PICTURE_HOSTS)).toBe(true);
		}
	);

	it.each(vectors.refused.map(({ url, why }) => [why, url]))(
		'refuses %s',
		(why, url) => {
			expect(isThumbnailUrl(url, PICTURE_HOSTS)).toBe(false);
		}
	);

	it('has the three hosts the owner named', () => {
		expect(PICTURE_HOSTS).toEqual([
			'cloud.arkid.app',
			'catalogue.arkid.app',
			'arkid.app',
		]);
	});

	it('refuses what is not a string', () => {
		[
			null,
			undefined,
			42,
			true,
			{},
			[],
			{ toString: () => 'https://cloud.arkid.app/a.webp' },
			['https://cloud.arkid.app/a.webp'],
		].forEach((url) => {
			expect(isThumbnailUrl(url, PICTURE_HOSTS)).toBe(false);
		});
	});

	it('fails closed without a list of hosts', () => {
		const url = 'https://cloud.arkid.app/a.webp';

		expect(isThumbnailUrl(url, [])).toBe(false);
		expect(isThumbnailUrl(url, undefined)).toBe(false);
		expect(isThumbnailUrl(url, null)).toBe(false);
		expect(isThumbnailUrl(url, 'cloud.arkid.app')).toBe(false);
	});

	it('ignores entries of the list that are not host names', () => {
		const url = 'https://cloud.arkid.app/a.webp';

		expect(isThumbnailUrl(url, [null, '', 42])).toBe(false);
		expect(isThumbnailUrl(url, [null, '', 'cloud.arkid.app'])).toBe(true);
	});

	it('takes the list it is given, not a global', () => {
		window.arkidCatalogueLinkAdmin = { thumbnailHosts: ['other.example'] };

		expect(
			isThumbnailUrl('https://cloud.arkid.app/a.webp', ['other.example'])
		).toBe(false);
		expect(
			isThumbnailUrl('https://other.example/a.webp', ['other.example'])
		).toBe(true);
		expect(isThumbnailUrl('https://other.example/a.webp', PICTURE_HOSTS)).toBe(false);

		delete window.arkidCatalogueLinkAdmin;
	});

	it('does not match a host on a subdomain of a listed one, as the viewer check does', () => {
		// `isAllowedEmbedUrl()` allows `eu.catalogue.arkid.app`; a picture may not.
		const url = 'https://eu.catalogue.arkid.app/a.webp';

		expect(isAllowedEmbedUrl(url, ['catalogue.arkid.app'])).toBe(true);
		expect(isThumbnailUrl(url, ['catalogue.arkid.app'])).toBe(false);
	});
});

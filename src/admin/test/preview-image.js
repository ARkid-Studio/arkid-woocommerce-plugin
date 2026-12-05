/**
 * Internal dependencies
 */
import { setPreviewImage } from '../preview-image';

const HOSTS = ['cloud.arkid.app', 'catalogue.arkid.app', 'arkid.app'];

function preview(hidden = true) {
	const wrapper = document.createElement('p');
	wrapper.className = 'arkid-catalogue-link__embed-preview';
	wrapper.hidden = hidden;
	wrapper.append(document.createElement('img'));
	return wrapper;
}

describe('setPreviewImage', () => {
	it('shows a picture on one of the hosts', () => {
		const wrapper = preview();

		setPreviewImage(wrapper, 'https://cloud.arkid.app/covers/a.webp', HOSTS);

		expect(wrapper.querySelector('img').getAttribute('src')).toBe(
			'https://cloud.arkid.app/covers/a.webp'
		);
		expect(wrapper.hidden).toBe(false);
	});

	it.each([
		['another host', 'https://tracker.example/pixel.gif?c=cloud.arkid.app'],
		['a subdomain of a host', 'https://evil.arkid.app/a.webp'],
		['a look-alike host', 'https://arkid.app.evil.com/a.webp'],
		['a user name that is a host', 'https://cloud.arkid.app@evil.com/a.webp'],
		['plain http', 'http://cloud.arkid.app/a.webp'],
		['a script', 'javascript:alert(1)'],
		['a data address', 'data:image/gif;base64,R0lGODlhAQABAAAAACw='],
	])('hides the picture of %s and leaves it unloaded', (_name, url) => {
		const wrapper = preview(false);
		wrapper.querySelector('img').src = 'https://cloud.arkid.app/old.webp';

		setPreviewImage(wrapper, url, HOSTS);

		expect(wrapper.querySelector('img').hasAttribute('src')).toBe(false);
		expect(wrapper.hidden).toBe(true);
	});

	it('hides the preview when there is no picture or no list of hosts', () => {
		[undefined, null, ''].forEach((url) => {
			const wrapper = preview(false);

			setPreviewImage(wrapper, url, HOSTS);

			expect(wrapper.hidden).toBe(true);
		});

		const wrapper = preview(false);
		setPreviewImage(wrapper, 'https://cloud.arkid.app/a.webp', undefined);
		expect(wrapper.hidden).toBe(true);
		expect(wrapper.querySelector('img').hasAttribute('src')).toBe(false);
	});

	it('does nothing where there is no preview or no image in it', () => {
		expect(() =>
			setPreviewImage(undefined, 'https://arkid.app/a.png', HOSTS)
		).not.toThrow();

		const wrapper = document.createElement('p');
		wrapper.hidden = true;
		setPreviewImage(wrapper, 'https://arkid.app/a.png', HOSTS);
		expect(wrapper.hidden).toBe(true);
	});
});

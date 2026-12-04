/* eslint-disable testing-library/no-unnecessary-act -- `root.render` is React's own, not a Testing Library call. */

/**
 * External dependencies
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';

/**
 * Internal dependencies
 */
import { LookPreview } from '../LookPreview';
import { VIEWER_SANDBOX } from '../../../shared/viewer-sandbox';

jest.mock(
	'@wordpress/components',
	() => require('./helpers/wp-mocks').components,
	{
		virtual: true,
	}
);
jest.mock('@wordpress/i18n', () => require('./helpers/wp-mocks').i18n, {
	virtual: true,
});

const URL = 'https://catalogue.arkid.app/embed/xyz?source=woocommerce';

let container;
let root;

async function show(props) {
	await act(async () => {
		root.render(<LookPreview name="ARkid Chair" version={0} {...props} />);
	});
}

beforeAll(() => {
	window.IS_REACT_ACT_ENVIRONMENT = true;
});

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = { allowedHosts: ['catalogue.arkid.app'] };
	container = document.createElement('div');
	document.body.append(container);
	root = createRoot(container);
});

afterEach(async () => {
	await act(async () => root.unmount());
	container.remove();
	delete window.arkidCatalogueLinkAdmin;
});

describe('the preview', () => {
	it('is the plain address of the viewer in a frame that may do no more than a viewer needs', async () => {
		await show({ embedUrl: URL });

		const frame = container.querySelector('iframe');
		expect(frame.src).toBe(URL);
		expect(frame.title).toBe('ARkid Chair 3D viewer');
		expect(frame.getAttribute('sandbox')).toBe(VIEWER_SANDBOX);
		expect(frame.getAttribute('allow')).toBe('xr-spatial-tracking');
		expect(frame.getAttribute('referrerpolicy')).toBe(
			'strict-origin-when-cross-origin'
		);
	});

	it('is not in the tab order, which the dialog could not keep the focus in', async () => {
		await show({ embedUrl: URL });

		expect(container.querySelector('iframe').getAttribute('tabindex')).toBe(
			'-1'
		);
	});

	it('says that it is loading until the viewer has', async () => {
		await show({ embedUrl: URL });

		expect(container.querySelector('[role="status"]').textContent).toBe(
			'Loading the viewer…'
		);

		await act(async () => {
			container
				.querySelector('iframe')
				.dispatchEvent(new window.Event('load'));
		});

		expect(container.querySelector('[role="status"]')).toBeNull();
	});

	it('is loaded again when the viewer was saved', async () => {
		await show({ embedUrl: URL, version: 0 });
		const before = container.querySelector('iframe');
		await act(async () => before.dispatchEvent(new window.Event('load')));

		await show({ embedUrl: URL, version: 1 });

		const after = container.querySelector('iframe');
		expect(after).not.toBe(before);
		expect(container.querySelector('[role="status"]')).not.toBeNull();
	});

	it('is not loaded again when nothing was saved', async () => {
		await show({ embedUrl: URL, version: 3 });
		const before = container.querySelector('iframe');

		await show({ embedUrl: URL, version: 3 });

		expect(container.querySelector('iframe')).toBe(before);
	});

	it.each([
		['an address on another host', 'https://evil.example/embed/xyz'],
		['a javascript address', 'javascript:alert(1)'],
		[
			'an address that is not https',
			'http://catalogue.arkid.app/embed/xyz',
		],
		['no address', ''],
		['an address that is not text', undefined],
	])('is not loaded for %s', async (name, url) => {
		await show({ embedUrl: url });

		expect(container.querySelector('iframe')).toBeNull();
		expect(container.textContent).toContain(
			'This viewer cannot be previewed here.'
		);
	});

	it('is not loaded when the server allowed no host', async () => {
		window.arkidCatalogueLinkAdmin = {};

		await show({ embedUrl: URL });

		expect(container.querySelector('iframe')).toBeNull();
	});

	it('names the frame without a name too', async () => {
		await show({ embedUrl: URL, name: '' });

		expect(container.querySelector('iframe').title).toBe('3D viewer');
	});
});

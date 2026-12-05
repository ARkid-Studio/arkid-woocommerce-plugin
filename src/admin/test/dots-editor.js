/**
 * Internal dependencies
 */
import { buildColorDots } from '../color-dots';
import { FLUSH_EVENT, SAVED_EVENT } from '../events';
import {
	flushAll,
	init as initDotsEditor,
	readColors,
	resetState,
} from '../dots-editor';
import { SAVE_DELAY } from '../color-saver';

const COLORS = [
	{ variant_id: 'r', name: 'Red', rgb: '#ff0000', enabled: true },
	{ variant_id: 'g', name: 'Green', rgb: '#00ff00', enabled: true },
	{ variant_id: 'b', name: 'Blue', rgb: '#0000ff', enabled: false },
];

const I18N = {
	colorsSaved: 'Colours saved.',
	colorsSaveFailed: 'The colours could not be saved.',
	lastColor: 'Show at least one colour.',
	dismissNotice: 'Dismiss',
};

function answerFor(variants, status = 200) {
	const body =
		status === 200
			? {
					embed_id: 'viewer-1',
					all_colors: COLORS.map((color) => ({
						...color,
						enabled: variants.includes(color.variant_id),
					})),
				}
			: { code: 'arkid_catalogue_link_refused', message: 'Not for you.' };
	return Promise.resolve({
		ok: status === 200,
		status,
		json: () => Promise.resolve(body),
	});
}

/**
 * A row of dots, as the server prints one for someone who may change the viewer.
 */
function addRow(embedId = 'viewer-1', colors = COLORS, parent = document.body) {
	const dots = buildColorDots(colors, I18N, { embedId, interactive: true });
	const cell = document.createElement('div');
	cell.append(dots);
	parent.append(cell);
	return dots;
}

function dotOf(wrapper, variantId) {
	return wrapper.querySelector(`[data-variant-id="${variantId}"]`);
}

function pressed(wrapper) {
	return Array.from(wrapper.children)
		.filter((dot) => dot.getAttribute('aria-pressed') === 'true')
		.map((dot) => dot.dataset.variantId);
}

async function settle() {
	// The save, then what follows it.
	await flushAll();
	await Promise.resolve();
}

beforeAll(() => {
	window.arkidCatalogueLinkAdmin = {
		restUrl: 'https://shop.test/wp-json/arkid-catalogue-link/v1/embeds',
		nonce: 'abc1234567',
		canWrite: true,
		i18n: I18N,
	};
	initDotsEditor();
});

beforeEach(() => {
	jest.useFakeTimers();
	document.body.innerHTML =
		'<div class="wrap"><hr class="wp-header-end"></div>';
	window.wp = { a11y: { speak: jest.fn() } };
	window.fetch = jest.fn((url, options) =>
		answerFor(JSON.parse(options.body).variants)
	);
});

afterEach(() => {
	resetState();
	jest.useRealTimers();
	delete window.fetch;
	delete window.wp;
});

describe('the dots of a viewer that may be changed', () => {
	it('are buttons: a click shows or hides the colour at once', () => {
		const wrapper = addRow();

		dotOf(wrapper, 'b').click();

		expect(pressed(wrapper)).toEqual(['r', 'g', 'b']);
		expect(dotOf(wrapper, 'b').classList.contains('is-hidden')).toBe(false);
		expect(dotOf(wrapper, 'b').dataset.state).toBe('shown');
		expect(dotOf(wrapper, 'b').title).toBe(
			'Blue: shown. Click to hide it.'
		);
		expect(window.fetch).not.toHaveBeenCalled();
	});

	it('save once the clicks have stopped, as one request', async () => {
		const wrapper = addRow();

		dotOf(wrapper, 'b').click();
		jest.advanceTimersByTime(SAVE_DELAY - 100);
		dotOf(wrapper, 'r').click();
		jest.advanceTimersByTime(SAVE_DELAY - 100);
		expect(window.fetch).not.toHaveBeenCalled();
		jest.advanceTimersByTime(100);

		expect(window.fetch).toHaveBeenCalledTimes(1);
		const [url, init] = window.fetch.mock.calls[0];
		expect(url).toBe(
			'https://shop.test/wp-json/arkid-catalogue-link/v1/embeds/viewer-1'
		);
		expect(init.method).toBe('POST');
		expect(init.headers['X-WP-Nonce']).toBe('abc1234567');
		expect(JSON.parse(init.body)).toEqual({ variants: ['g', 'b'] });
		await settle();
	});

	it('say they are saving, then announce that they are saved', async () => {
		const wrapper = addRow();

		dotOf(wrapper, 'b').click();
		expect(wrapper.getAttribute('aria-busy')).toBe('true');

		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(wrapper.hasAttribute('aria-busy')).toBe(false);
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			'Colours saved.',
			'polite'
		);
	});

	it('keep the focus on the dot that was clicked', async () => {
		const wrapper = addRow();
		const dot = dotOf(wrapper, 'b');
		dot.focus();

		dot.click();
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(dot.ownerDocument.activeElement).toBe(dot);
	});

	it('refuse to hide the last colour, and say so', () => {
		const wrapper = addRow('viewer-1', [
			COLORS[0],
			{ ...COLORS[1], enabled: false },
		]);

		dotOf(wrapper, 'r').click();

		expect(pressed(wrapper)).toEqual(['r']);
		expect(
			document.querySelector('.arkid-catalogue-link__list-notice')
				.textContent
		).toContain('Show at least one colour.');
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			'Show at least one colour.',
			'assertive'
		);
		jest.advanceTimersByTime(SAVE_DELAY);
		expect(window.fetch).not.toHaveBeenCalled();
	});

	it('change together wherever the same viewer is shown', async () => {
		const first = addRow();
		const second = addRow();
		const other = addRow('viewer-2');

		dotOf(first, 'b').click();

		expect(pressed(second)).toEqual(['r', 'g', 'b']);
		expect(pressed(other)).toEqual(['r', 'g']);
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();
		expect(window.fetch).toHaveBeenCalledTimes(1);
	});

	it('take a click on the second row of the same viewer from what is shown there', async () => {
		const first = addRow();
		const second = addRow();

		dotOf(first, 'b').click();
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();
		dotOf(second, 'r').click();
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(JSON.parse(window.fetch.mock.calls[1][1].body)).toEqual({
			variants: ['g', 'b'],
		});
		expect(pressed(first)).toEqual(['g', 'b']);
	});

	it('are put back, with a notice, when the save is refused', async () => {
		window.fetch.mockImplementation(() => answerFor([], 403));
		const wrapper = addRow();

		dotOf(wrapper, 'b').click();
		expect(pressed(wrapper)).toEqual(['r', 'g', 'b']);
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(pressed(wrapper)).toEqual(['r', 'g']);
		expect(dotOf(wrapper, 'b').dataset.state).toBe('hidden');
		const notice = document.querySelector(
			'.arkid-catalogue-link__list-notice'
		);
		expect(notice.classList.contains('notice-error')).toBe(true);
		expect(notice.textContent).toContain('The colours could not be saved.');
		expect(notice.textContent).toContain('Not for you.');
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			expect.stringContaining('Not for you.'),
			'assertive'
		);
	});

	it('are put back on every row of the viewer when the save is refused', async () => {
		window.fetch.mockImplementation(() => answerFor([], 403));
		const first = addRow();
		const second = addRow();

		dotOf(first, 'b').click();
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(pressed(first)).toEqual(['r', 'g']);
		expect(pressed(second)).toEqual(['r', 'g']);
	});

	it('draw again when ARkid answers with other colours', async () => {
		window.fetch.mockImplementation(() =>
			Promise.resolve({
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve({
						embed_id: 'viewer-1',
						all_colors: [
							{
								variant_id: 'r',
								name: 'Red',
								rgb: '#ff0000',
								enabled: true,
							},
							{
								variant_id: 'y',
								name: 'Yellow',
								rgb: '#ffff00',
								enabled: true,
							},
						],
					}),
			})
		);
		const wrapper = addRow();

		dotOf(wrapper, 'b').click();
		jest.advanceTimersByTime(SAVE_DELAY);
		await settle();

		expect(
			Array.from(wrapper.children, (d) => d.dataset.variantId)
		).toEqual(['r', 'y']);
		expect(wrapper.getAttribute('role')).toBe('group');
		expect(wrapper.children[1].tagName).toBe('BUTTON');
	});
});

describe('leaving the page', () => {
	it('sends what is waiting, in a request that outlives the page', async () => {
		const wrapper = addRow();
		dotOf(wrapper, 'b').click();

		window.dispatchEvent(new Event('pagehide'));

		expect(window.fetch).toHaveBeenCalledTimes(1);
		expect(window.fetch.mock.calls[0][1].keepalive).toBe(true);
		expect(JSON.parse(window.fetch.mock.calls[0][1].body)).toEqual({
			variants: ['r', 'g', 'b'],
		});
		jest.advanceTimersByTime(SAVE_DELAY * 2);
		await settle();
		expect(window.fetch).toHaveBeenCalledTimes(1);
	});

	it('does the same when the tab is hidden, and not when it is shown', () => {
		const wrapper = addRow();
		dotOf(wrapper, 'b').click();

		Object.defineProperty(document, 'visibilityState', {
			configurable: true,
			get: () => 'visible',
		});
		document.dispatchEvent(new Event('visibilitychange'));
		expect(window.fetch).not.toHaveBeenCalled();

		Object.defineProperty(document, 'visibilityState', {
			configurable: true,
			get: () => 'hidden',
		});
		document.dispatchEvent(new Event('visibilitychange'));
		expect(window.fetch).toHaveBeenCalledTimes(1);
		expect(window.fetch.mock.calls[0][1].keepalive).toBe(true);

		delete document.visibilityState;
	});
});

describe('the dialog that edits the look', () => {
	it('has the clicks that are waiting sent before it reads the viewer', async () => {
		const wrapper = addRow();
		dotOf(wrapper, 'b').click();

		const pending = [];
		document.dispatchEvent(
			new CustomEvent(FLUSH_EVENT, { detail: { pending } })
		);

		expect(window.fetch).toHaveBeenCalledTimes(1);
		expect(pending).toHaveLength(1);
		await Promise.all(pending);
		expect(wrapper.hasAttribute('aria-busy')).toBe(false);
	});

	it('shows what it saved on every row of the viewer', () => {
		const first = addRow();
		const second = addRow();

		document.dispatchEvent(
			new CustomEvent(SAVED_EVENT, {
				detail: {
					embed: {
						embed_id: 'VIEWER-1',
						all_colors: [
							{ ...COLORS[0], enabled: false },
							COLORS[1],
							COLORS[2],
						],
					},
				},
			})
		);

		expect(pressed(first)).toEqual(['g']);
		expect(pressed(second)).toEqual(['g']);
		expect(dotOf(first, 'r').title).toBe('Red: hidden. Click to show it.');
	});

	it('drops the clicks that were waiting when it saved', () => {
		const wrapper = addRow();
		dotOf(wrapper, 'b').click();

		document.dispatchEvent(
			new CustomEvent(SAVED_EVENT, {
				detail: { embed: { embed_id: 'viewer-1', all_colors: COLORS } },
			})
		);
		jest.advanceTimersByTime(SAVE_DELAY * 2);

		expect(window.fetch).not.toHaveBeenCalled();
		expect(pressed(wrapper)).toEqual(['r', 'g']);
	});

	it('is ignored when what it saved cannot be read', () => {
		const wrapper = addRow();

		document.dispatchEvent(
			new CustomEvent(SAVED_EVENT, {
				detail: { embed: { all_colors: [] } },
			})
		);

		expect(pressed(wrapper)).toEqual(['r', 'g']);
	});
});

describe('readColors', () => {
	it('reads the colours a row shows, in order', () => {
		const wrapper = addRow();

		expect(readColors(wrapper)).toEqual(COLORS);
	});
});

describe('dots that are only pictures', () => {
	it('are not saved when they are clicked', () => {
		const dots = buildColorDots(COLORS, I18N, { embedId: 'viewer-1' });
		document.body.append(dots);

		dots.firstChild.click();

		expect(window.fetch).not.toHaveBeenCalled();
		expect(dots.firstChild.tagName).toBe('SPAN');
		expect(dots.hasAttribute('role')).toBe(false);
	});
});

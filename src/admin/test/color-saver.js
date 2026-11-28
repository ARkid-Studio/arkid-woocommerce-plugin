/**
 * Internal dependencies
 */
import {
	ColorSaver,
	SAVE_DELAY,
	colorsOf,
	enabledVariants,
	toggleColor,
} from '../color-saver';

const RED = { variant_id: 'r', name: 'Red', rgb: '#ff0000', enabled: true };
const GREEN = { variant_id: 'g', name: 'Green', rgb: '#00ff00', enabled: true };
const BLUE = { variant_id: 'b', name: 'Blue', rgb: '#0000ff', enabled: false };
const COLORS = [RED, GREEN, BLUE];

function shown(colors) {
	return colors.filter((color) => color.enabled).map((c) => c.variant_id);
}

/**
 * A request that is answered when the test says so.
 */
function deferred() {
	let resolve;
	const promise = new Promise((done) => {
		resolve = done;
	});
	return { promise, resolve };
}

/**
 * ARkid's answer: the viewer, with the colours that were asked for shown.
 */
function savedAnswer(variants, colors = COLORS) {
	return {
		ok: true,
		data: {
			all_colors: colors.map((color) => ({
				...color,
				enabled: variants.includes(color.variant_id),
			})),
		},
	};
}

function make(options = {}) {
	const events = { change: [], saved: [], failed: [], busy: [] };
	const send =
		options.send ||
		jest.fn((id, variants) => Promise.resolve(savedAnswer(variants)));
	const saver = new ColorSaver({
		embedId: 'viewer',
		colors: COLORS,
		send,
		onChange: (colors) => events.change.push(colors),
		onSaved: (colors) => events.saved.push(colors),
		onFailed: (result) => events.failed.push(result),
		onBusy: (busy) => events.busy.push(busy),
	});
	return { saver, send, events };
}

beforeEach(() => {
	jest.useFakeTimers();
});

afterEach(() => {
	jest.useRealTimers();
});

describe('enabledVariants', () => {
	it('lists the shown colours in display order', () => {
		expect(enabledVariants(COLORS)).toEqual(['r', 'g']);
		expect(enabledVariants([BLUE, GREEN, RED])).toEqual(['g', 'r']);
	});
});

describe('toggleColor', () => {
	it('switches one colour and leaves every place as it was', () => {
		const { colors } = toggleColor(COLORS, 'b');

		expect(colors.map((color) => color.variant_id)).toEqual([
			'r',
			'g',
			'b',
		]);
		expect(shown(colors)).toEqual(['r', 'g', 'b']);
		expect(COLORS[2].enabled).toBe(false);
	});

	it('keeps the shown colours in display order when an earlier one comes back', () => {
		const start = [
			{ ...RED, enabled: false },
			GREEN,
			{ ...BLUE, enabled: true },
		];

		expect(shown(toggleColor(start, 'r').colors)).toEqual(['r', 'g', 'b']);
	});

	it('refuses to hide the last colour', () => {
		const one = [RED, { ...GREEN, enabled: false }];

		expect(toggleColor(one, 'r')).toEqual({ reason: 'last' });
	});

	it('refuses a colour the viewer does not have', () => {
		expect(toggleColor(COLORS, 'x')).toEqual({ reason: 'unknown' });
	});
});

describe('colorsOf', () => {
	it('reads the colours of an answer', () => {
		expect(
			colorsOf({
				all_colors: [{ variant_id: 'a', name: 'A', rgb: '#000000' }],
			})
		).toEqual([
			{ variant_id: 'a', name: 'A', rgb: '#000000', enabled: true },
		]);
	});

	it('is null for an answer it cannot use for a save, or that lists a colour it cannot', () => {
		expect(colorsOf(null)).toBeNull();
		expect(colorsOf({})).toBeNull();
		expect(colorsOf({ all_colors: [] })).toBeNull();
		expect(
			colorsOf({ all_colors: [{ variant_id: '', name: 'A' }] })
		).toBeNull();
		expect(
			colorsOf({ all_colors: [{ variant_id: 'a', name: 'A' }, 'x'] })
		).toBeNull();
	});
});

describe('ColorSaver', () => {
	it('shows a click at once and saves it after a pause in the clicks', async () => {
		const { saver, send, events } = make();

		expect(saver.toggle('b')).toEqual({ ok: true });

		expect(shown(events.change[0])).toEqual(['r', 'g', 'b']);
		expect(send).not.toHaveBeenCalled();

		jest.advanceTimersByTime(SAVE_DELAY - 1);
		expect(send).not.toHaveBeenCalled();

		jest.advanceTimersByTime(1);
		expect(send).toHaveBeenCalledTimes(1);
		expect(send).toHaveBeenCalledWith('viewer', ['r', 'g', 'b'], {
			keepalive: false,
		});
		await saver.running;
	});

	it('waits 800 milliseconds, and makes a row of clicks one request', async () => {
		expect(SAVE_DELAY).toBe(800);
		const { saver, send } = make();

		saver.toggle('b');
		jest.advanceTimersByTime(500);
		saver.toggle('r');
		jest.advanceTimersByTime(500);
		saver.toggle('b');
		jest.advanceTimersByTime(799);
		expect(send).not.toHaveBeenCalled();
		jest.advanceTimersByTime(1);

		expect(send).toHaveBeenCalledTimes(1);
		expect(send.mock.calls[0][1]).toEqual(['g']);
		await saver.running;
	});

	it('says what is waiting or out, and when it is not', async () => {
		const { saver, events } = make();

		saver.toggle('b');
		saver.toggle('r');
		jest.advanceTimersByTime(SAVE_DELAY);
		await saver.running;

		expect(events.busy).toEqual([true, false]);
		expect(saver.busy).toBe(false);
	});

	it('takes the answer of ARkid as the state, and says it was saved', async () => {
		const { saver, events } = make();

		saver.toggle('b');
		jest.advanceTimersByTime(SAVE_DELAY);
		await saver.running;

		expect(events.saved).toHaveLength(1);
		expect(shown(saver.colors)).toEqual(['r', 'g', 'b']);
		expect(shown(saver.confirmed)).toEqual(['r', 'g', 'b']);
		// The click and then ARkid's answer.
		expect(events.change).toHaveLength(2);
	});

	it('does not hide the last colour', () => {
		const { saver, send, events } = make();

		saver.toggle('g');
		expect(saver.toggle('r')).toEqual({ ok: false, reason: 'last' });

		expect(shown(saver.colors)).toEqual(['r']);
		expect(events.change).toHaveLength(1);
		jest.advanceTimersByTime(SAVE_DELAY);
		expect(send.mock.calls[0][1]).toEqual(['r']);
	});

	describe('a refusal', () => {
		it('reports it and restores what was shown before', async () => {
			const failure = { ok: false, status: 422, message: 'No.' };
			const send = jest.fn(() => Promise.resolve(failure));
			const { saver, events } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			await saver.running;

			expect(events.failed).toEqual([failure]);
			expect(shown(saver.colors)).toEqual(['r', 'g']);
			expect(shown(events.change.at(-1))).toEqual(['r', 'g']);
			expect(events.saved).toHaveLength(0);
			expect(saver.busy).toBe(false);
		});

		it('goes back to what ARkid last said, not to what the page started with', async () => {
			const send = jest
				.fn()
				.mockResolvedValueOnce(savedAnswer(['r', 'g', 'b']))
				.mockResolvedValueOnce({ ok: false, status: 502 });
			const { saver } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			await saver.running;
			saver.toggle('r');
			jest.advanceTimersByTime(SAVE_DELAY);
			await saver.running;

			expect(shown(saver.colors)).toEqual(['r', 'g', 'b']);
		});

		it('drops the clicks that were waiting on top of the refused ones', async () => {
			const first = deferred();
			const send = jest
				.fn()
				.mockReturnValueOnce(first.promise)
				.mockResolvedValue(savedAnswer(['r', 'g']));
			const { saver } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			saver.toggle('r');
			first.resolve({ ok: false, status: 502 });
			await saver.running;
			jest.advanceTimersByTime(SAVE_DELAY * 2);

			expect(shown(saver.colors)).toEqual(['r', 'g']);
			expect(send).toHaveBeenCalledTimes(1);
			expect(saver.busy).toBe(false);
		});
	});

	describe('order', () => {
		it('sends one request at a time, and the clicks made meanwhile after it', async () => {
			const first = deferred();
			const send = jest
				.fn()
				.mockReturnValueOnce(first.promise)
				.mockImplementation((id, variants) =>
					Promise.resolve(savedAnswer(variants))
				);
			const { saver } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			expect(send).toHaveBeenCalledTimes(1);

			saver.toggle('r');
			jest.advanceTimersByTime(SAVE_DELAY);
			expect(send).toHaveBeenCalledTimes(1);

			first.resolve(savedAnswer(['r', 'g', 'b']));
			await saver.running;

			expect(send).toHaveBeenCalledTimes(2);
			expect(send.mock.calls[0][1]).toEqual(['r', 'g', 'b']);
			expect(send.mock.calls[1][1]).toEqual(['g', 'b']);
			expect(shown(saver.colors)).toEqual(['g', 'b']);
		});

		it('keeps what was clicked while a request was out, when its answer comes', async () => {
			const first = deferred();
			const send = jest
				.fn()
				.mockReturnValueOnce(first.promise)
				.mockImplementation((id, variants) =>
					Promise.resolve(savedAnswer(variants))
				);
			const { saver } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			saver.toggle('r');
			first.resolve(savedAnswer(['r', 'g', 'b']));
			await first.promise;
			await Promise.resolve();

			// The answer is about an older state: it must not undo the click.
			expect(shown(saver.colors)).toEqual(['g', 'b']);
			jest.advanceTimersByTime(SAVE_DELAY);
			await saver.running;
			expect(send.mock.calls[1][1]).toEqual(['g', 'b']);
		});
	});

	describe('leaving the page', () => {
		it('sends what is waiting at once, and so that the request outlives the page', async () => {
			const { saver, send } = make();

			saver.toggle('b');
			const done = saver.flush({ keepalive: true });

			expect(send).toHaveBeenCalledWith('viewer', ['r', 'g', 'b'], {
				keepalive: true,
			});
			await done;
			jest.advanceTimersByTime(SAVE_DELAY * 2);
			expect(send).toHaveBeenCalledTimes(1);
		});

		it('has nothing to do when nothing is waiting', async () => {
			const { saver, send } = make();

			await saver.flush({ keepalive: true });

			expect(send).not.toHaveBeenCalled();
		});

		it('waits for the request that is out, and does not send it twice', async () => {
			const first = deferred();
			const send = jest.fn().mockReturnValueOnce(first.promise);
			const { saver } = make({ send });

			saver.toggle('b');
			jest.advanceTimersByTime(SAVE_DELAY);
			const done = saver.flush();
			first.resolve(savedAnswer(['r', 'g', 'b']));
			await done;

			expect(send).toHaveBeenCalledTimes(1);
		});
	});

	describe('a save made elsewhere', () => {
		it('is taken as the state, and the clicks that were waiting are dropped', () => {
			const { saver, send, events } = make();
			saver.toggle('b');

			saver.confirm([RED, { ...GREEN, enabled: false }, BLUE]);
			jest.advanceTimersByTime(SAVE_DELAY * 2);

			expect(send).not.toHaveBeenCalled();
			expect(shown(saver.colors)).toEqual(['r']);
			expect(shown(events.change.at(-1))).toEqual(['r']);
			expect(saver.busy).toBe(false);
		});
	});
});

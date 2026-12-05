/**
 * ARkid Catalogue Link — the autosave behind the clickable colour dots of one
 * viewer.
 *
 * What it keeps to, in the order a person meets it:
 *
 * - A click shows at once. The save waits until the clicks stop for 800 ms, so a
 *   row of clicks is one request.
 * - A viewer shows at least one colour: the click that would hide the last one is
 *   refused.
 * - Saves go one at a time. A second request sent while the first is out could be
 *   handled by the server first, and the older state would win. What was clicked
 *   meanwhile is sent when the first is answered.
 * - A request that is refused puts the colours back as ARkid last confirmed them,
 *   and drops the clicks that were waiting on top of the refused ones.
 * - An answer is ARkid's state; it replaces the local one unless newer clicks
 *   are waiting.
 * - Leaving the page sends what is waiting now (`flush`).
 *
 * No DOM here: `dots-editor.js` shows the colours and sends the requests, which
 * is what lets the rules be tested with fake timers.
 */

/** How long the clicks on the dots of one viewer gather before they are saved. */
export const SAVE_DELAY = 800;

/**
 * The ids of the colours to show, in display order: what ARkid's `variants` is.
 *
 * @param {Array} colors The colours of a viewer, all of them.
 * @return {string[]} The ids of the ones that are shown.
 */
export function enabledVariants(colors) {
	return colors
		.filter((color) => color.enabled)
		.map((color) => color.variant_id);
}

/**
 * The colours with one switched.
 *
 * Every colour keeps its place, so the shown ones keep their display order, and
 * the hidden ones stay where they are.
 *
 * @param {Array}  colors    The colours of a viewer, all of them.
 * @param {string} variantId The colour to switch.
 * @return {{colors?: Array, reason?: string}} The new colours; or `reason`, `last` when that would hide the last colour, `unknown` for a colour the viewer does not have.
 */
export function toggleColor(colors, variantId) {
	const index = colors.findIndex((color) => color.variant_id === variantId);
	if (index < 0) {
		return { reason: 'unknown' };
	}

	const next = colors.map((color, position) =>
		position === index ? { ...color, enabled: !color.enabled } : color
	);

	return next.some((color) => color.enabled)
		? { colors: next }
		: { reason: 'last' };
}

/**
 * The colours of an answer of the route, or null when it has none.
 *
 * @param {*} data The viewer as the plugin's route sends it.
 * @return {Array|null} Each colour as `{variant_id, name, rgb, enabled}`.
 */
export function colorsOf(data) {
	const list = data?.all_colors;
	if (!Array.isArray(list) || !list.length) {
		return null;
	}

	const colors = list
		.filter(
			(color) =>
				color &&
				typeof color.variant_id === 'string' &&
				color.variant_id !== '' &&
				typeof color.name === 'string'
		)
		.map((color) => ({
			variant_id: color.variant_id,
			name: color.name,
			rgb: typeof color.rgb === 'string' ? color.rgb : '',
			enabled: color.enabled !== false,
		}));

	return colors.length === list.length ? colors : null;
}

export class ColorSaver {
	/**
	 * @param {Object}   options
	 * @param {string}   options.embedId  The viewer.
	 * @param {Array}    options.colors   Its colours as they are shown now.
	 * @param {Function} options.send     `(embedId, variants, {keepalive}) => Promise<{ok, data?, message?, errors?}>`.
	 * @param {Function} options.onChange `(colors)` The colours to show changed.
	 * @param {Function} options.onSaved  `(colors)` A save was answered.
	 * @param {Function} options.onFailed `(result)` A save was refused; the colours are back as they were.
	 * @param {Function} options.onBusy   `(busy)` Whether there is something to save or being saved.
	 * @param {number=}  options.delay    The pause in the clicks, in milliseconds.
	 */
	constructor({
		embedId,
		colors,
		send,
		onChange = () => {},
		onSaved = () => {},
		onFailed = () => {},
		onBusy = () => {},
		delay = SAVE_DELAY,
	}) {
		this.embedId = embedId;
		this.colors = colors;
		this.confirmed = colors;
		this.send = send;
		this.onChange = onChange;
		this.onSaved = onSaved;
		this.onFailed = onFailed;
		this.onBusy = onBusy;
		this.delay = delay;
		this.timer = null;
		this.running = null;
		this.again = false;
		this.keepalive = false;
		this.busy = false;
	}

	/**
	 * Switch a colour, now; it is saved after a pause in the clicks.
	 *
	 * @param {string} variantId The colour.
	 * @return {{ok: boolean, reason?: string}} `reason` is `last` or `unknown` when nothing was switched.
	 */
	toggle(variantId) {
		const result = toggleColor(this.colors, variantId);
		if (!result.colors) {
			return { ok: false, reason: result.reason };
		}

		this.colors = result.colors;
		this.onChange(this.colors);

		window.clearTimeout(this.timer);
		this.timer = window.setTimeout(() => {
			this.timer = null;
			this.save();
		}, this.delay);
		this.setBusy();

		return { ok: true };
	}

	/**
	 * Save what is waiting, now.
	 *
	 * @param {Object=}  options
	 * @param {boolean=} options.keepalive Let the request outlive the page.
	 * @return {Promise<void>} Settled when nothing is waiting or out any more.
	 */
	flush({ keepalive = false } = {}) {
		if (this.timer === null && this.running === null) {
			return Promise.resolve();
		}
		if (this.timer !== null) {
			window.clearTimeout(this.timer);
			this.timer = null;
			return this.save({ keepalive });
		}
		// Only a request is out: the page may be about to go, and it was sent
		// with `keepalive` as every one is.
		return this.running;
	}

	/**
	 * Take ARkid's word for the colours, as after a save made elsewhere (the
	 * dialog). Clicks that are waiting are dropped.
	 *
	 * @param {Array} colors The colours of the viewer, all of them.
	 */
	confirm(colors) {
		window.clearTimeout(this.timer);
		this.timer = null;
		this.again = false;
		this.colors = colors;
		this.confirmed = colors;
		this.onChange(colors);
		this.setBusy();
	}

	/**
	 * Cancel what is waiting.
	 */
	dispose() {
		window.clearTimeout(this.timer);
		this.timer = null;
	}

	save({ keepalive = false } = {}) {
		if (this.running !== null) {
			// Sent when the request that is out is answered, so that the two cannot
			// reach the server in the other order.
			this.again = true;
			this.keepalive = this.keepalive || keepalive;
			return this.running;
		}

		this.running = this.drain(keepalive).finally(() => {
			this.running = null;
			this.setBusy();
		});
		this.setBusy();

		return this.running;
	}

	async drain(keepalive) {
		let again = false;
		do {
			this.again = false;
			const sent = this.colors;
			// eslint-disable-next-line no-await-in-loop -- One request at a time is the point.
			const result = await this.send(
				this.embedId,
				enabledVariants(sent),
				{ keepalive: keepalive || this.keepalive }
			);

			if (!result.ok) {
				this.refuse(result);
				return;
			}

			this.confirmed = colorsOf(result.data) || sent;
			// Newer clicks are waiting: they were made on top of what was sent, so
			// the local state stays and goes out next.
			if (this.timer === null && !this.again) {
				this.colors = this.confirmed;
				this.onChange(this.colors);
			}
			this.onSaved(this.confirmed);
			again = this.again;
		} while (again);
	}

	refuse(result) {
		window.clearTimeout(this.timer);
		this.timer = null;
		this.again = false;
		this.colors = this.confirmed;
		this.onChange(this.colors);
		this.onFailed(result);
	}

	setBusy() {
		const busy = this.timer !== null || this.running !== null;
		if (busy !== this.busy) {
			this.busy = busy;
			this.onBusy(busy);
		}
	}
}

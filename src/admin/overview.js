/**
 * ARkid Catalogue Link — the Overview page.
 *
 * The page is complete without a script: the trend chart lists every series, one
 * under the other, and the period is chosen with a button. This script only makes
 * the two nicer:
 *
 *  - the trend shows one series at a time, chosen with a group of toggle buttons
 *    (`aria-pressed`), and says which one is showing;
 *  - the period form is sent as soon as another period is chosen.
 */

export const TREND_SELECTOR = '[data-arkid-trend]';
export const PERIOD_SELECTOR = '.arkid-catalogue-link__period';

const MODES_SELECTOR = '.arkid-catalogue-link__trend-modes';
const MODE_SELECTOR = '.arkid-catalogue-link__trend-mode';
const PANEL_SELECTOR = '.arkid-catalogue-link__trend-panel';
const APPLY_SELECTOR = '.arkid-catalogue-link__period-apply';

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

/**
 * Say something to a screen reader.
 *
 * @param {string} message What to say.
 */
function announce(message) {
	const speak = window.wp?.a11y?.speak;
	if (typeof speak === 'function') {
		speak(message, 'polite');
	}
}

/**
 * Make a trend chart a toggle between its series.
 *
 * @param {HTMLElement} root The chart (`[data-arkid-trend]`).
 */
export function initTrend(root) {
	const modes = root.querySelector(MODES_SELECTOR);
	const buttons = [...root.querySelectorAll(MODE_SELECTOR)];
	const panels = [...root.querySelectorAll(PANEL_SELECTOR)];
	if (!modes || buttons.length === 0 || panels.length === 0) {
		return;
	}

	const show = (series, spoken) => {
		buttons.forEach((button) => {
			button.setAttribute(
				'aria-pressed',
				button.dataset.series === series ? 'true' : 'false'
			);
		});
		panels.forEach((panel) => {
			panel.hidden = panel.dataset.series !== series;
		});

		const pressed = buttons.find(
			(button) => button.dataset.series === series
		);
		const template = settings().i18n?.showingSeries;
		if (spoken && pressed && typeof template === 'string') {
			announce(template.replace('%s', () => pressed.textContent.trim()));
		}
	};

	buttons.forEach((button) => {
		button.addEventListener('click', () =>
			show(button.dataset.series, true)
		);
	});

	root.classList.add('is-enhanced');
	modes.hidden = false;
	show(
		(
			buttons.find(
				(button) => button.getAttribute('aria-pressed') === 'true'
			) || buttons[0]
		).dataset.series,
		false
	);
}

/**
 * Send the period form when another period is chosen.
 *
 * @param {HTMLFormElement} form The period form.
 */
export function initPeriod(form) {
	const select = form.querySelector('select');
	if (!select) {
		return;
	}

	const apply = form.querySelector(APPLY_SELECTOR);
	if (apply) {
		apply.hidden = true;
	}
	select.addEventListener('change', () => {
		if (typeof form.requestSubmit === 'function') {
			form.requestSubmit();
		} else {
			form.submit();
		}
	});
}

/**
 * Enhance what the page has.
 */
export function init() {
	document.querySelectorAll(TREND_SELECTOR).forEach(initTrend);
	document.querySelectorAll(PERIOD_SELECTOR).forEach(initPeriod);
}

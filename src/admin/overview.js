/**
 * ARkid Catalogue Link — the Overview page.
 *
 * The page is complete without a script: the trend chart lists every series, one
 * under the other. This script only makes the trend a toggle: it shows one
 * series at a time, chosen with a group of toggle buttons (`aria-pressed`), and
 * says which one is showing.
 *
 * The period form is not touched. It is sent with its own "Apply" button: a
 * select that sends the page when it changes would reload it on the first arrow
 * key of someone who is only looking through the choices.
 */

export const TREND_SELECTOR = '[data-arkid-trend]';

const MODES_SELECTOR = '.arkid-catalogue-link__trend-modes';
const MODE_SELECTOR = '.arkid-catalogue-link__trend-mode';
const PANEL_SELECTOR = '.arkid-catalogue-link__trend-panel';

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
 * Enhance what the page has.
 */
export function init() {
	document.querySelectorAll(TREND_SELECTOR).forEach(initTrend);
}

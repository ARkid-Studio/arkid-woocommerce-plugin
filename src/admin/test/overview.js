/**
 * Internal dependencies
 */
import { init, initPeriod, initTrend } from '../overview';

const SERIES = ['impressions', 'interactions', 'ar'];

function trendMarkup() {
	const buttons = SERIES.map(
		(series, index) =>
			`<button type="button" class="button arkid-catalogue-link__trend-mode" data-series="${series}" aria-pressed="${
				index === 0 ? 'true' : 'false'
			}">${series}</button>`
	).join('');
	const panels = SERIES.map(
		(series) =>
			`<div class="arkid-catalogue-link__trend-panel" data-series="${series}"></div>`
	).join('');

	return `<div data-arkid-trend>
		<div class="arkid-catalogue-link__trend-modes" role="group" hidden>${buttons}</div>
		${panels}
	</div>`;
}

function pressed() {
	return [...document.querySelectorAll('.arkid-catalogue-link__trend-mode')]
		.filter((button) => button.getAttribute('aria-pressed') === 'true')
		.map((button) => button.dataset.series);
}

function shown() {
	return [...document.querySelectorAll('.arkid-catalogue-link__trend-panel')]
		.filter((panel) => !panel.hidden)
		.map((panel) => panel.dataset.series);
}

beforeEach(() => {
	window.arkidCatalogueLinkAdmin = { i18n: { showingSeries: 'Showing %s.' } };
	window.wp = { a11y: { speak: jest.fn() } };
});

afterEach(() => {
	document.body.innerHTML = '';
	delete window.arkidCatalogueLinkAdmin;
	delete window.wp;
});

describe('the trend toggle', () => {
	it('shows the toggle and the first series only', () => {
		document.body.innerHTML = trendMarkup();

		initTrend(document.querySelector('[data-arkid-trend]'));

		expect(
			document.querySelector('.arkid-catalogue-link__trend-modes').hidden
		).toBe(false);
		expect(shown()).toEqual(['impressions']);
		expect(pressed()).toEqual(['impressions']);
		expect(
			document
				.querySelector('[data-arkid-trend]')
				.classList.contains('is-enhanced')
		).toBe(true);
	});

	it('says nothing when it only sets the page up', () => {
		document.body.innerHTML = trendMarkup();

		initTrend(document.querySelector('[data-arkid-trend]'));

		expect(window.wp.a11y.speak).not.toHaveBeenCalled();
	});

	it('switches to the series that is pressed, and says which one shows', () => {
		document.body.innerHTML = trendMarkup();
		initTrend(document.querySelector('[data-arkid-trend]'));

		document
			.querySelector(
				'[data-series="ar"].arkid-catalogue-link__trend-mode'
			)
			.click();

		expect(shown()).toEqual(['ar']);
		expect(pressed()).toEqual(['ar']);
		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			'Showing ar.',
			'polite'
		);
	});

	it('keeps exactly one series pressed when the same button is pressed again', () => {
		document.body.innerHTML = trendMarkup();
		initTrend(document.querySelector('[data-arkid-trend]'));
		const button = document.querySelector(
			'[data-series="interactions"].arkid-catalogue-link__trend-mode'
		);

		button.click();
		button.click();

		expect(shown()).toEqual(['interactions']);
		expect(pressed()).toEqual(['interactions']);
	});

	it('does not read a series name as a replacement pattern', () => {
		document.body.innerHTML = trendMarkup();
		document.querySelector(
			'[data-series="ar"].arkid-catalogue-link__trend-mode'
		).textContent = "$& $' AR";
		initTrend(document.querySelector('[data-arkid-trend]'));

		document
			.querySelector(
				'[data-series="ar"].arkid-catalogue-link__trend-mode'
			)
			.click();

		expect(window.wp.a11y.speak).toHaveBeenCalledWith(
			"Showing $& $' AR.",
			'polite'
		);
	});

	it('leaves a chart without a toggle as it is, every series visible', () => {
		document.body.innerHTML =
			'<div data-arkid-trend><div class="arkid-catalogue-link__trend-panel" data-series="impressions"></div></div>';

		initTrend(document.querySelector('[data-arkid-trend]'));

		expect(shown()).toEqual(['impressions']);
		expect(
			document
				.querySelector('[data-arkid-trend]')
				.classList.contains('is-enhanced')
		).toBe(false);
	});

	it('works without the screen reader helper', () => {
		delete window.wp;
		document.body.innerHTML = trendMarkup();
		initTrend(document.querySelector('[data-arkid-trend]'));

		expect(() =>
			document
				.querySelector(
					'[data-series="ar"].arkid-catalogue-link__trend-mode'
				)
				.click()
		).not.toThrow();
		expect(shown()).toEqual(['ar']);
	});
});

describe('the period form', () => {
	function formMarkup() {
		return `<form class="arkid-catalogue-link__period">
			<select name="days"><option value="7">7</option><option value="30" selected>30</option></select>
			<button type="submit" class="button arkid-catalogue-link__period-apply">Apply</button>
		</form>`;
	}

	it('is sent when another period is chosen, without the button', () => {
		document.body.innerHTML = formMarkup();
		const form = document.querySelector('form');
		form.requestSubmit = jest.fn();
		initPeriod(form);

		const select = form.querySelector('select');
		select.value = '7';
		select.dispatchEvent(new Event('change', { bubbles: true }));

		expect(form.requestSubmit).toHaveBeenCalledTimes(1);
		expect(
			form.querySelector('.arkid-catalogue-link__period-apply').hidden
		).toBe(true);
	});

	it('falls back to submit where requestSubmit does not exist', () => {
		document.body.innerHTML = formMarkup();
		const form = document.querySelector('form');
		form.requestSubmit = undefined;
		form.submit = jest.fn();
		initPeriod(form);

		form.querySelector('select').dispatchEvent(new Event('change'));

		expect(form.submit).toHaveBeenCalledTimes(1);
	});
});

describe('init', () => {
	it('sets up every chart and form of the page', () => {
		document.body.innerHTML = `${trendMarkup()}<form class="arkid-catalogue-link__period"><select></select><button class="arkid-catalogue-link__period-apply"></button></form>`;

		init();

		expect(shown()).toEqual(['impressions']);
		expect(
			document.querySelector('.arkid-catalogue-link__period-apply').hidden
		).toBe(true);
	});

	it('does nothing on a page that has neither', () => {
		document.body.innerHTML = '<p>Another screen</p>';

		expect(() => init()).not.toThrow();
	});
});

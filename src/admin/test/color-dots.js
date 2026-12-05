/**
 * Internal dependencies
 */
import {
	buildColorDots,
	dotActionLabel,
	dotLabel,
	safeColor,
	setDotState,
} from '../color-dots';

const COPPER = {
	variant_id: 'v1',
	name: 'Copper',
	rgb: '#B55F39',
	enabled: true,
};
const GRAPHITE = {
	variant_id: 'v2',
	name: 'Graphite',
	rgb: '#929498',
	enabled: false,
};

describe('safeColor', () => {
	it.each([
		['#b55f39', '#b55f39'],
		['#B55F39', '#b55f39'],
		['#fa0', '#fa0'],
		['b55f39', ''],
		['red', ''],
		['rgb(0,0,0)', ''],
		['#fff;color:red', ''],
		['#ffff', ''],
		['', ''],
		[null, ''],
		[undefined, ''],
		[123456, ''],
	])('%p -> %p', (given, expected) => {
		expect(safeColor(given)).toBe(expected);
	});
});

describe('dotLabel', () => {
	it('says shown or hidden in the given words', () => {
		const i18n = {
			colorShown: '%s: sichtbar',
			colorHidden: '%s: versteckt',
		};

		expect(dotLabel('Copper', true, i18n)).toBe('Copper: sichtbar');
		expect(dotLabel('Copper', false, i18n)).toBe('Copper: versteckt');
	});

	it('falls back to English', () => {
		expect(dotLabel('Copper', true)).toBe('Copper: shown');
		expect(dotLabel('Copper', false)).toBe('Copper: hidden');
	});

	it('does not read a colour name as a replacement pattern', () => {
		expect(dotLabel('Sand $& Sky', true)).toBe('Sand $& Sky: shown');
	});
});

describe('buildColorDots', () => {
	it('is null for a viewer without colours', () => {
		expect(buildColorDots([])).toBeNull();
		expect(buildColorDots(undefined)).toBeNull();
		expect(buildColorDots(null)).toBeNull();
		expect(buildColorDots('red')).toBeNull();
	});

	it('draws a dot per colour in order, with the state in words', () => {
		const dots = buildColorDots([COPPER, GRAPHITE]);
		const [first, second] = dots.children;

		expect(dots.className).toBe('arkid-catalogue-link__dots');
		expect(dots.children).toHaveLength(2);
		expect(first.getAttribute('aria-label')).toBe('Copper: shown');
		expect(first.title).toBe('Copper: shown');
		expect(first.dataset.state).toBe('shown');
		expect(first.dataset.variantId).toBe('v1');
		expect(first.style.getPropertyValue('--arkid-dot')).toBe('#b55f39');
		expect(first.classList.contains('is-hidden')).toBe(false);
		expect(second.getAttribute('aria-label')).toBe('Graphite: hidden');
		expect(second.dataset.state).toBe('hidden');
		expect(second.classList.contains('is-hidden')).toBe(true);
		expect(first.getAttribute('role')).toBe('img');
	});

	it('treats a colour without the flag as shown, as the server does', () => {
		const dots = buildColorDots([{ name: 'Plain', rgb: '#000000' }]);

		expect(dots.firstChild.dataset.state).toBe('shown');
	});

	it('uses the translated words it is given', () => {
		const dots = buildColorDots([GRAPHITE], {
			colorHidden: '%s: versteckt',
		});

		expect(dots.firstChild.getAttribute('aria-label')).toBe(
			'Graphite: versteckt'
		);
	});

	it('builds with the DOM so that names cannot become markup', () => {
		const dots = buildColorDots([
			{
				variant_id: 'v"><script>x</script>',
				name: '"><img src=x onerror=alert(1)>',
				rgb: 'red;background:url(https://evil.example/x)',
				enabled: true,
			},
		]);

		expect(dots.querySelector('script')).toBeNull();
		expect(dots.querySelector('img')).toBeNull();
		expect(dots.outerHTML).not.toContain('evil.example');
		expect(dots.firstChild.hasAttribute('style')).toBe(false);
		expect(dots.firstChild.getAttribute('aria-label')).toBe(
			'"><img src=x onerror=alert(1)>: shown'
		);
	});

	it('skips an entry that is not a colour', () => {
		expect(buildColorDots([null, 'red', { rgb: '#000' }])).toBeNull();
		expect(buildColorDots([null, COPPER]).children).toHaveLength(1);
	});
});

describe('dotActionLabel', () => {
	it('says the state and what a click does, in the given words', () => {
		const i18n = {
			colorShownAction: '%s: sichtbar. Klicken zum Verstecken.',
			colorHiddenAction: '%s: versteckt. Klicken zum Zeigen.',
		};

		expect(dotActionLabel('Copper', true, i18n)).toBe(
			'Copper: sichtbar. Klicken zum Verstecken.'
		);
		expect(dotActionLabel('Copper', false, i18n)).toBe(
			'Copper: versteckt. Klicken zum Zeigen.'
		);
	});

	it('falls back to English, and does not read a name as a pattern', () => {
		expect(dotActionLabel('Sand $& Sky', true)).toBe(
			'Sand $& Sky: shown. Click to hide it.'
		);
		expect(dotActionLabel('Copper', false)).toBe(
			'Copper: hidden. Click to show it.'
		);
	});
});

describe('buildColorDots that are buttons', () => {
	const options = { embedId: 'viewer-1', interactive: true };

	it('draws a pressed button for a shown colour and a plain one for a hidden colour', () => {
		const dots = buildColorDots([COPPER, GRAPHITE], {}, options);
		const [first, second] = dots.children;

		expect(dots.dataset.embedId).toBe('viewer-1');
		expect(dots.getAttribute('role')).toBe('group');
		expect(dots.getAttribute('aria-label')).toBe('Colours');
		expect(first.tagName).toBe('BUTTON');
		expect(first.type).toBe('button');
		expect(first.hasAttribute('data-interactive')).toBe(true);
		expect(first.getAttribute('aria-pressed')).toBe('true');
		expect(first.getAttribute('aria-label')).toBe('Copper');
		expect(first.title).toBe('Copper: shown. Click to hide it.');
		expect(first.hasAttribute('role')).toBe(false);
		expect(second.getAttribute('aria-pressed')).toBe('false');
		expect(second.title).toBe('Graphite: hidden. Click to show it.');
		expect(second.classList.contains('is-hidden')).toBe(true);
		expect(second.dataset.variantId).toBe('v2');
		expect(second.dataset.name).toBe('Graphite');
	});

	it('uses the translated group name', () => {
		const dots = buildColorDots(
			[COPPER],
			{ colorsGroup: 'Farben' },
			options
		);

		expect(dots.getAttribute('aria-label')).toBe('Farben');
	});

	it('names the row after its viewer, so that it is told apart from the others', () => {
		const dots = buildColorDots(
			[COPPER],
			{ colorsGroupNamed: 'Farben von %s' },
			{ ...options, name: 'Felix $& Tower' }
		);

		expect(dots.getAttribute('aria-label')).toBe(
			'Farben von Felix $& Tower'
		);
		expect(
			buildColorDots(
				[COPPER],
				{},
				{ ...options, name: 'Felix Tower' }
			).getAttribute('aria-label')
		).toBe('Colours of Felix Tower');
	});

	it('are pictures when the viewer is not known, or a colour cannot be named in a save', () => {
		const unknown = buildColorDots([COPPER], {}, { interactive: true });
		const noId = buildColorDots(
			[COPPER, { name: 'Plain', rgb: '#000000' }],
			{},
			options
		);

		expect(unknown.firstChild.tagName).toBe('SPAN');
		expect(unknown.hasAttribute('role')).toBe(false);
		expect(noId.firstChild.tagName).toBe('SPAN');
		expect(noId.dataset.embedId).toBe('viewer-1');
	});

	it('are pictures unless they are asked to be buttons', () => {
		const dots = buildColorDots([COPPER], {}, { embedId: 'viewer-1' });

		expect(dots.firstChild.tagName).toBe('SPAN');
	});
});

describe('setDotState', () => {
	it('turns a picture from shown to hidden and back, in words', () => {
		const dot = buildColorDots([COPPER]).firstChild;

		setDotState(dot, 'Copper', false);
		expect(dot.classList.contains('is-hidden')).toBe(true);
		expect(dot.dataset.state).toBe('hidden');
		expect(dot.getAttribute('aria-label')).toBe('Copper: hidden');
		expect(dot.title).toBe('Copper: hidden');

		setDotState(dot, 'Copper', true);
		expect(dot.classList.contains('is-hidden')).toBe(false);
		expect(dot.getAttribute('aria-label')).toBe('Copper: shown');
	});

	it('turns a button from pressed to not pressed without renaming it', () => {
		const dot = buildColorDots(
			[COPPER],
			{},
			{
				embedId: 'viewer-1',
				interactive: true,
			}
		).firstChild;

		setDotState(dot, 'Copper', false);

		expect(dot.getAttribute('aria-pressed')).toBe('false');
		expect(dot.getAttribute('aria-label')).toBe('Copper');
		expect(dot.title).toBe('Copper: hidden. Click to show it.');
	});
});

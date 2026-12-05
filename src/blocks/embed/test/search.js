/**
 * Internal dependencies
 */
import { SEARCH_DELAY, SEARCH_FROM, withPicked } from '../search';

const ROWS = [
	{ value: 'a', label: '#1 - Felix - Tower' },
	{ value: 'b', label: '#2 - Felix - Chair' },
	{ value: 'c', label: '#3 - Acme - Sofa' },
];

describe('withPicked', () => {
	it('lists what the search found', () => {
		expect(withPicked([ROWS[1]], ROWS, '')).toEqual([ROWS[1]]);
	});

	it('does not list the picked viewer twice', () => {
		expect(withPicked([ROWS[1], ROWS[2]], ROWS, 'b')).toEqual([
			ROWS[1],
			ROWS[2],
		]);
	});

	it('keeps the picked viewer in the list when the search did not find it', () => {
		expect(withPicked([ROWS[2]], ROWS, 'a')).toEqual([ROWS[0], ROWS[2]]);
	});

	it('keeps it when the search found nothing', () => {
		expect(withPicked([], ROWS, 'a')).toEqual([ROWS[0]]);
	});

	it('adds nothing for a viewer the account does not list', () => {
		expect(withPicked([ROWS[2]], ROWS, 'gone')).toEqual([ROWS[2]]);
	});
});

describe('the search settings', () => {
	it('is offered for a list too long for a dropdown, and waits for the typing', () => {
		expect(SEARCH_FROM).toBeGreaterThan(1);
		expect(SEARCH_DELAY).toBeGreaterThan(0);
	});
});

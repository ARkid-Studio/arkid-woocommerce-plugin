/**
 * The search of the block's viewer picker: when it is offered, how long it
 * waits for the typing to stop, and which viewers the list shows.
 *
 * Plain JavaScript with no WordPress package, so that it can be tested.
 */

/** The search is offered from this many viewers; fewer fit a dropdown. */
export const SEARCH_FROM = 6;

/** Milliseconds the search waits after the last key before it asks the server. */
export const SEARCH_DELAY = 300;

/**
 * The rows to list: those the search found, and the viewer that is picked, even
 * when the search did not find it, so that the dropdown never shows a value it
 * has no option for.
 *
 * @param {Array}  found    The rows the search found, or the whole list.
 * @param {Array}  all      The whole list, which has the picked viewer's row.
 * @param {string} pickedId The picked viewer, '' for none.
 * @return {Array} The rows, the picked viewer first when it was added.
 */
export function withPicked(found, all, pickedId) {
	if (!pickedId || found.some((row) => row.value === pickedId)) {
		return found;
	}
	const picked = all.find((row) => row.value === pickedId);
	return picked ? [picked, ...found] : found;
}

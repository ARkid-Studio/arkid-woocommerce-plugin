/**
 * ARkid Catalogue Link — the picture under the viewer picker of the product edit
 * screen.
 *
 * It shows what the picker's payload says, so the address is checked here the way
 * the server checks the one it keeps (`isThumbnailUrl()`).
 */

/**
 * Internal dependencies
 */
import { isThumbnailUrl } from '../shared/viewer-url';

/**
 * Show a picture in the preview of the meta box, or hide the preview.
 *
 * @param {Element|undefined} wrapper  The preview; it holds the `img`.
 * @param {*}                 imageUrl The picture's address from ARkid, '' for none.
 * @param {Array}             hosts    The hosts a picture may come from.
 */
export function setPreviewImage(wrapper, imageUrl, hosts) {
	const img = wrapper?.querySelector('img');
	if (!img) {
		return;
	}
	if (isThumbnailUrl(imageUrl, hosts)) {
		img.src = imageUrl;
		wrapper.hidden = false;
	} else {
		img.removeAttribute('src');
		wrapper.hidden = true;
	}
}

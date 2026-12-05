/**
 * ARkid Catalogue Link — the viewer picker.
 *
 * One picker for the product edit screen and for the Products list's link
 * dialog: a selectWoo select that searches the plugin's REST route as you type.
 * A result shows the viewer's thumbnail, its number, brand and product, its type
 * and its colours, and, for the viewers whose names match the product, a
 * "Suggested" badge; the route lists those first. A brand dropdown beside it
 * narrows the list to one brand.
 *
 * Everything that comes from ARkid (names, notes, addresses) is put into the
 * page with the DOM's text and attribute setters, never as markup.
 */

/**
 * Internal dependencies
 */
import { buildColorDots } from './color-dots';
import { request } from './rest';
import { isThumbnailUrl } from '../shared/viewer-url';

/** The longest search the route takes. */
const SEARCH_MAX = 200;

function settings() {
	return window.arkidCatalogueLinkAdmin || {};
}

/**
 * The query of one search of the viewers.
 *
 * @param {Object}  query           What is asked.
 * @param {string=} query.term      What was typed.
 * @param {string=} query.brand     The brand to keep, '' for all.
 * @param {*=}      query.productId The product the viewers are suggested for.
 * @return {Object} The parameters of the request.
 */
export function pickerParams({ term, brand, productId } = {}) {
	// The route refuses a longer search; what was typed past it finds nothing more.
	const params = { search: (term || '').slice(0, SEARCH_MAX) };
	if (brand) {
		params.brand = brand;
	}
	const id = Number.parseInt(productId, 10);
	if (Number.isInteger(id) && id > 0) {
		params.for_product = id;
	}
	return params;
}

/**
 * The answer of the route as the rows selectWoo lists. A row that is not an
 * object with an id is left out.
 *
 * @param {*} data The route's JSON.
 * @return {Array} The rows.
 */
export function pickerRows(data) {
	if (!Array.isArray(data)) {
		return [];
	}
	return data
		.filter(
			(row) => row && typeof row === 'object' && row.value !== undefined
		)
		.map((row) => ({
			id: String(row.value),
			text: typeof row.label === 'string' ? row.label : String(row.value),
			embed: row.embed && typeof row.embed === 'object' ? row.embed : {},
			suggested: row.suggested === true,
		}));
}

function element(tag, className, text) {
	const node = document.createElement(tag);
	if (className) {
		node.className = className;
	}
	if (text !== undefined) {
		node.textContent = text;
	}
	return node;
}

/**
 * The line a viewer is known by: "#12 Brand Product".
 *
 * @param {Object} embed The viewer.
 * @return {string} The name, or '' when the payload has none.
 */
export function viewerTitle(embed) {
	const number = embed.row_number > 0 ? `#${embed.row_number}` : '';
	return [number, embed.brand_name, embed.product_name]
		.filter((part) => typeof part === 'string' && part.trim() !== '')
		.join(' ')
		.trim();
}

/**
 * The second line of a result: the day the viewer was made and its note.
 *
 * @param {Object} embed The viewer.
 * @return {string} The text, or ''.
 */
export function viewerDetail(embed) {
	const created =
		typeof embed.created === 'string'
			? (embed.created.match(/^\d{4}-\d{2}-\d{2}/) || [''])[0]
			: '';
	const note =
		typeof embed.internal_note === 'string'
			? embed.internal_note.trim()
			: '';
	return [created, note].filter(Boolean).join(' · ');
}

/**
 * One row of the results: the thumbnail, the name, what kind of viewer it is,
 * whether it is suggested for the product, and its colours.
 *
 * @param {Object} result The row; `embed` is the route's payload.
 * @param {Object} i18n   The translated strings.
 * @return {string|HTMLElement} What to show for the result.
 */
export function buildResult(result, i18n = {}) {
	const embed = result.embed;
	if (result.loading || !embed || typeof embed !== 'object') {
		return result.text;
	}

	const row = element('span', 'arkid-catalogue-link__result');

	if (isThumbnailUrl(embed.image, settings().thumbnailHosts)) {
		const image = element('img', 'arkid-catalogue-link__result-image');
		image.src = embed.image;
		image.alt = '';
		image.width = 40;
		image.height = 40;
		image.loading = 'lazy';
		row.append(image);
	}

	const body = element('span', 'arkid-catalogue-link__result-body');
	body.append(
		element(
			'span',
			'arkid-catalogue-link__result-title',
			viewerTitle(embed) || result.text
		)
	);
	const detail = viewerDetail(embed);
	if (detail) {
		body.append(
			element('span', 'arkid-catalogue-link__result-detail', detail)
		);
	}
	row.append(body);

	const side = element('span', 'arkid-catalogue-link__result-side');
	if (result.suggested) {
		side.append(
			element(
				'span',
				'arkid-catalogue-link__badge arkid-catalogue-link__badge--info',
				i18n.suggested || 'Suggested'
			)
		);
	}
	if (typeof embed.type === 'string' && embed.type !== '') {
		const type = element(
			'span',
			'arkid-catalogue-link__type-badge',
			embed.type.toUpperCase()
		);
		type.dataset.type = embed.type.toUpperCase();
		side.append(type);
	}
	const dots = buildColorDots(embed.all_colors, i18n);
	if (dots) {
		side.append(dots);
	}
	if (side.childElementCount) {
		row.append(side);
	}

	return row;
}

/**
 * Ask the route for the brands of the account, as every other request of the
 * admin scripts goes (`rest.js`), so that a page left open past its nonce still
 * gets them.
 *
 * @param {string} url The route.
 * @return {Promise<string[]>} The brands; none when they cannot be had.
 */
export async function loadBrands(url) {
	const answer = await request(url);
	if (!answer.ok || !Array.isArray(answer.data)) {
		return [];
	}
	return answer.data.filter((name) => typeof name === 'string' && name !== '');
}

/**
 * Fill the brand dropdown, and show it when there is a brand to choose between
 * (one brand would filter nothing). Keeps its first option, "All brands", and
 * the brand that is chosen if it is still one.
 *
 * @param {HTMLSelectElement} select The dropdown.
 * @param {string[]}          brands The brands.
 * @return {boolean} Whether the dropdown is shown.
 */
export function fillBrands(select, brands) {
	const chosen = select.value;
	[...select.options].slice(1).forEach((option) => option.remove());
	brands.forEach((name) => {
		const option = document.createElement('option');
		option.value = name;
		option.textContent = name;
		select.append(option);
	});
	select.value = brands.includes(chosen) ? chosen : '';

	const shown = brands.length > 1;
	const wrapper = select.closest('.arkid-catalogue-link__brand-filter');
	if (wrapper) {
		wrapper.hidden = !shown;
	}
	return shown;
}

/**
 * Put a dropdown that is kept inside a positioned parent right under (or, when
 * it opens upwards, right over) its field.
 *
 * selectWoo works out the dropdown's `left` from where its parent is, but its
 * `top` from where the page is, which is only the same thing for a parent at the
 * top of the page. In a dialog, which sits in the middle of the screen, the
 * dropdown would open far below its field. The position is measured and
 * corrected after selectWoo has set it, so that it is right whether or not a
 * later selectWoo corrects `top` itself.
 *
 * @param {Object} instance The select's `select2` instance.
 */
export function alignDropdown(instance) {
	const dropdown = instance?.dropdown;
	if (!dropdown || typeof dropdown._positionDropdown !== 'function') {
		return;
	}

	const position = dropdown._positionDropdown;
	dropdown._positionDropdown = function positionInside(...args) {
		position.apply(this, args);

		const wrapper = this.$dropdownContainer?.[0];
		const field = this.$container?.[0];
		const panel = wrapper?.querySelector('.select2-dropdown');
		if (!wrapper || !field || !panel) {
			return;
		}

		const fieldBox = field.getBoundingClientRect();
		const above = this.$dropdown?.hasClass('select2-dropdown--above');
		const wanted = above
			? fieldBox.top - panel.offsetHeight
			: fieldBox.bottom;
		const delta = wanted - wrapper.getBoundingClientRect().top;
		if (Math.abs(delta) > 0.5) {
			wrapper.style.top = `${
				(Number.parseFloat(wrapper.style.top) || 0) + delta
			}px`;
		}
	};
}

/**
 * Turn a select into the viewer picker.
 *
 * @param {HTMLSelectElement} select                 The select.
 * @param {Object}            options
 * @param {HTMLElement=}      options.dropdownParent Where the dropdown is put; the dialog, for a picker in one.
 * @param {Element=}          options.brandSelect    The brand dropdown beside the picker.
 * @param {Function=}         options.productId      Gives the product the viewers are suggested for.
 * @param {boolean=}          options.allowClear     Whether the choice can be cleared; default yes.
 * @return {Object|null} The jQuery object of the select, or null without selectWoo.
 */
export function initPicker(select, options = {}) {
	const $ = window.jQuery;
	if (!$ || !$.fn || !$.fn.selectWoo) {
		return null;
	}

	const config = settings();
	const i18n = config.i18n || {};
	const $select = $(select);
	const restUrl = $select.data('rest-url') || config.restUrl;
	const nonce = $select.data('rest-nonce') || config.nonce;
	if (!restUrl) {
		return null;
	}

	const productId = () =>
		typeof options.productId === 'function'
			? options.productId()
			: select.dataset.productId;

	const args = {
		placeholder:
			$select.data('placeholder') ||
			i18n.searchPlaceholder ||
			'Search viewers…',
		allowClear: options.allowClear !== false,
		minimumInputLength: 0,
		width: '100%',
		ajax: {
			delay: 200,
			url: restUrl,
			dataType: 'json',
			headers: { 'X-WP-Nonce': nonce },
			data(params) {
				return pickerParams({
					term: params.term,
					brand: options.brandSelect ? options.brandSelect.value : '',
					productId: productId(),
				});
			},
			processResults(data) {
				return { results: pickerRows(data) };
			},
		},
		templateResult: (result) => buildResult(result, i18n),
		language: {
			noResults: () => i18n.noResults || 'No viewers found.',
			searching: () => i18n.searching || 'Searching…',
			errorLoading: () => i18n.loadError || 'Could not load viewers.',
		},
	};
	if (options.dropdownParent) {
		args.dropdownParent = $(options.dropdownParent);
	}

	$select.selectWoo(args);

	if (options.dropdownParent) {
		alignDropdown($select.data('select2'));
	}

	return $select;
}

/**
 * Fill the brand dropdown from the plugin's route, once.
 *
 * @param {HTMLSelectElement} brandSelect The dropdown.
 * @return {Promise<boolean>} Whether it is shown.
 */
export async function bindBrands(brandSelect) {
	const config = settings();
	const brands = await loadBrands(config.brandsUrl);
	return fillBrands(brandSelect, brands);
}

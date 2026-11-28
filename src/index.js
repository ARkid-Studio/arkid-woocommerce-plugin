/**
 * ARkid Catalogue Link — admin scripts.
 *
 *  - Reveal/Hide toggle for the API key field on the integration settings page.
 *  - jQuery + Select2 ajax picker for the product edit meta box.
 *  - "Refresh" link on the Viewers list (vanilla — just a page reload).
 *  - Thumbnails, a brand filter, "Suggested" viewers and colour dots in the
 *    picker's results, and colour dots under the selected viewer.
 *  - Colour dots that are buttons, for whoever may change a viewer: a click
 *    shows or hides the colour and is saved to ARkid.
 *  - The viewer preview dialog of the Viewers list and the product meta box,
 *    and the "Edit look" button beside it (the dialog is `admin/look/`).
 *  - Link, change and unlink a viewer from the Products list.
 *  - The viewer that the "Create new viewer" dialog made for the product edit
 *    screen is chosen in the picker.
 *  - The Overview's trend toggle and period form.
 *  - A REST nonce that is renewed before it expires, so a save made as the page
 *    is left does not meet an expired one.
 */

/**
 * Internal dependencies
 */
import './index.scss';
import { buildColorDots } from './admin/color-dots';
import { forgetIfLinked } from './admin/created-memory';
import { CREATED_EVENT } from './admin/events';
import { init as initDotsEditor } from './admin/dots-editor';
import { init as initLinkDialog } from './admin/link-dialog';
import { init as initOverview } from './admin/overview';
import { init as initPreviewDialog } from './admin/preview-dialog';
import { keepNonceFresh } from './admin/rest';
import { bindBrands, initPicker } from './admin/viewer-picker';

const config = window.arkidCatalogueLinkAdmin || {};

function bindRevealToggles() {
	document
		.querySelectorAll('.arkid-catalogue-link__reveal')
		.forEach((button) => {
			button.addEventListener('click', () => {
				const targetId = button.dataset.target;
				if (!targetId) {
					return;
				}
				const input = document.getElementById(targetId);
				if (!input) {
					return;
				}
				const next = input.type === 'password' ? 'text' : 'password';
				input.type = next;
				button.setAttribute(
					'aria-pressed',
					next === 'text' ? 'true' : 'false'
				);
				button.textContent =
					next === 'text'
						? config.i18n?.hide || 'Hide'
						: config.i18n?.reveal || 'Reveal';
			});
		});
}

function bindRemoveViewerButtons() {
	const $ = window.jQuery;
	document
		.querySelectorAll('.arkid-catalogue-link__remove-viewer')
		.forEach((button) => {
			button.addEventListener('click', () => {
				const targetId = button.dataset.target;
				if (!targetId) {
					return;
				}
				const select = document.getElementById(targetId);
				if (!select) {
					return;
				}
				// Trigger change — the picker's own change handler will
				// hide the Remove button and the image preview.
				if ($ && $.fn && $.fn.selectWoo) {
					$(select).val('').trigger('change');
				} else {
					select.value = '';
					select.dispatchEvent(
						new Event('change', { bubbles: true })
					);
				}
			});
		});
}

/* eslint-disable @typescript-eslint/no-use-before-define -- Function declarations are hoisted; call order reflects flow. */

function bindEmbedPicker() {
	document
		.querySelectorAll(
			'.arkid-catalogue-link__metabox .arkid-catalogue-link__embed-picker'
		)
		.forEach((select) => {
			const brandSelect = select
				.closest('.arkid-catalogue-link__metabox')
				?.querySelector('.arkid-catalogue-link__brand-select');
			const $select = initPicker(select, { brandSelect });
			if (!$select) {
				return;
			}
			if (brandSelect) {
				bindBrands(brandSelect);
			}

			// Live preview update on Select2 pick — uses the embed payload
			// attached to the ajax result.
			$select.on('select2:select', (event) => {
				const embed = event.params?.data?.embed;
				updatePreview($select, embed?.image || '');
				updateColors($select, embed);
				updatePreviewButton($select, embed);
				updateLookButton($select, embed);
				toggleRemoveButton($select, true);
			});

			// Catches every clear path: Select2's allowClear `x`, the Remove
			// button (programmatic `val('').trigger('change')`), and any
			// future call site.
			$select.on('change', () => {
				syncLinkNotice($select);
				const value = $select.val();
				if (value === '' || value === null) {
					updatePreview($select, '');
					updateColors($select, null);
					updatePreviewButton($select, null);
					updateLookButton($select, null);
					toggleRemoveButton($select, false);
				}
			});
		});
}

/**
 * The notice above the picker describes the viewer that is saved. Once the
 * selection differs from it the notice is about something else, so hide it;
 * it comes back if the merchant goes back to the saved viewer.
 *
 * @param {Object} $select The picker, as a jQuery object.
 */
function syncLinkNotice($select) {
	const notice = $select
		.closest('.arkid-catalogue-link__metabox')
		.find('.arkid-catalogue-link__link-notice')[0];
	if (!notice) {
		return;
	}
	const saved = $select.attr('data-saved-id') || '';
	notice.hidden = String($select.val() || '') !== saved;
}

/**
 * Show the colours of the selected viewer under its image: buttons for whoever
 * may change the viewer, pictures for the rest.
 *
 * @param {Object}      $select The picker, as a jQuery object.
 * @param {Object|null} embed   The viewer's REST payload.
 */
function updateColors($select, embed) {
	const box = $select.closest('.arkid-catalogue-link__metabox');
	const wrapper = box.find('.arkid-catalogue-link__embed-colors')[0];
	if (!wrapper) {
		return;
	}
	const interactive = Boolean(config.canWrite && embed?.can_edit);
	const dots = buildColorDots(embed?.all_colors, config.i18n, {
		embedId: embed?.embed_id || '',
		interactive,
		name: `${embed?.brand_name || ''} ${embed?.product_name || ''}`.trim(),
	});
	wrapper.replaceChildren(...(dots ? [dots] : []));
	wrapper.hidden = !dots;

	const hint = box.find('.arkid-catalogue-link__embed-colors-hint')[0];
	if (hint) {
		hint.hidden = !dots || !dots.querySelector('[data-interactive]');
	}
}

/**
 * Point the Preview button at the selected viewer, or hide it.
 *
 * The address is not trusted here: the dialog checks it against the allowed
 * hosts before it loads anything.
 *
 * @param {Object}      $select The picker, as a jQuery object.
 * @param {Object|null} embed   The viewer's REST payload.
 */
function updatePreviewButton($select, embed) {
	const button = $select
		.closest('.arkid-catalogue-link__metabox')
		.find('.arkid-catalogue-link__preview')[0];
	if (!button) {
		return;
	}
	if (!embed || !embed.embed_url) {
		['embed-url', 'product-name', 'edit-url', 'analytics-url'].forEach(
			(name) => button.removeAttribute(`data-${name}`)
		);
		button.hidden = true;
		return;
	}
	button.setAttribute('data-embed-url', embed.embed_url);
	button.setAttribute(
		'data-product-name',
		`${embed.brand_name || ''} ${embed.product_name || ''}`.trim()
	);
	button.setAttribute('data-edit-url', embed.edit_url || '');
	button.setAttribute('data-analytics-url', embed.analytics_url || '');
	button.hidden = false;
}

/**
 * Point the "Edit look" button at the selected viewer, or hide it.
 *
 * @param {Object}      $select The picker, as a jQuery object.
 * @param {Object|null} embed   The viewer's REST payload.
 */
function updateLookButton($select, embed) {
	const button = $select
		.closest('.arkid-catalogue-link__metabox')
		.find('.arkid-catalogue-link__edit-look')[0];
	if (!button) {
		return;
	}
	if (!embed || !embed.embed_id || !config.canWrite) {
		['embed-id', 'product-name'].forEach((name) =>
			button.removeAttribute(`data-${name}`)
		);
		button.hidden = true;
		return;
	}
	button.setAttribute('data-embed-id', embed.embed_id);
	button.setAttribute(
		'data-product-name',
		`${embed.brand_name || ''} ${embed.product_name || ''}`.trim()
	);
	button.hidden = false;
}

function updatePreview($select, imageUrl) {
	const wrapper = $select
		.closest('.arkid-catalogue-link__metabox')
		.find('.arkid-catalogue-link__embed-preview')[0];
	if (!wrapper) {
		return;
	}
	const img = wrapper.querySelector('img');
	if (!img) {
		return;
	}
	if (imageUrl) {
		img.src = imageUrl;
		wrapper.hidden = false;
	} else {
		img.removeAttribute('src');
		wrapper.hidden = true;
	}
}

function toggleRemoveButton($select, visible) {
	const button = $select
		.closest('.arkid-catalogue-link__metabox')
		.find('.arkid-catalogue-link__remove-viewer')[0];
	if (button) {
		button.hidden = !visible;
	}
}

/**
 * Choose the viewer that the "Create new viewer" dialog made, as if it had been
 * picked from the list: the picker, the picture, the colours, the buttons. It is
 * linked when the product is saved, like any other choice.
 *
 * @param {Object} detail What the dialog announced: the product, the viewer and its name.
 */
function chooseCreated(detail) {
	const $ = window.jQuery;
	const embed = detail?.embed;
	const id = typeof embed?.embed_id === 'string' ? embed.embed_id : '';
	const select = document.querySelector(
		'.arkid-catalogue-link__metabox .arkid-catalogue-link__embed-picker'
	);
	if (!$ || !select || !id) {
		return;
	}

	const $select = $(select);
	const text =
		typeof detail.label === 'string' && detail.label ? detail.label : id;
	if (
		!$select.find('option').filter((_, option) => option.value === id)
			.length
	) {
		$select.append(new window.Option(text, id, true, true));
	}
	$select.val(id).trigger('change');
	// What a pick from the list triggers, with the same payload, for the
	// handlers of `bindEmbedPicker()`.
	$select.trigger({
		type: 'select2:select',
		params: { data: { id, text, embed } },
	});
}

/**
 * The product edit screen forgets a viewer that was made for it once the
 * product has been saved with it.
 */
function forgetLinkedCreation() {
	document
		.querySelectorAll(
			'.arkid-catalogue-link__metabox .arkid-catalogue-link__create-viewer[data-product-id]'
		)
		.forEach((button) => {
			const select = document.getElementById(
				'arkid_catalogue_link_embed_id'
			);
			forgetIfLinked(
				button.dataset.productId,
				select?.dataset.savedId || ''
			);
		});
}

function init() {
	bindRevealToggles();
	bindEmbedPicker();
	bindRemoveViewerButtons();
	document.addEventListener(CREATED_EVENT, (event) =>
		chooseCreated(event.detail)
	);
	forgetLinkedCreation();
	initPreviewDialog();
	initLinkDialog();
	initDotsEditor();
	initOverview();
	keepNonceFresh();
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', init);
} else {
	init();
}

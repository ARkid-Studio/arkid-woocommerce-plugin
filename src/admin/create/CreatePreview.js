/**
 * ARkid Catalogue Link — the preview of the dialog that creates a viewer.
 *
 * This is the one place the dialog shows what is being made, and it takes only
 * the model: today its picture, because a viewer that does not exist yet has no
 * address to show. A preview that follows the look as it is edited would be a
 * change to this component alone, and to nothing that holds it (the look dialog's
 * own preview, `../look/LookPreview.js`, is the same kind of seam).
 *
 * The picture comes from ARkid and is shown only when it is an https address on
 * one of the hosts the server names (`thumbnailHosts`).
 */

/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { isThumbnailUrl } from '../../shared/viewer-url';

/**
 * @param {Object}      props
 * @param {Object|null} props.product The model that is chosen, whole, or null.
 */
export function CreatePreview({ product }) {
	return (
		<section
			className="arkid-catalogue-link__look-preview"
			aria-labelledby="arkid-catalogue-link-create-preview-title"
		>
			<h3 id="arkid-catalogue-link-create-preview-title">
				{__('Preview', 'arkid-catalogue-link')}
			</h3>
			{product &&
			isThumbnailUrl(
				product.image,
				window.arkidCatalogueLinkAdmin?.thumbnailHosts
			) ? (
				<img
					className="arkid-catalogue-link__create-image"
					src={product.image}
					alt=""
					width="320"
					height="320"
				/>
			) : null}
			<p className="description">
				{product
					? __(
							'You can look at the viewer once it is created.',
							'arkid-catalogue-link'
						)
					: __(
							'Choose a model to see its picture.',
							'arkid-catalogue-link'
						)}
			</p>
		</section>
	);
}

/**
 * ARkid Catalogue Link — the preview of the look dialog.
 *
 * This is the one place the dialog shows the viewer, and it takes only the
 * viewer's address: today the plain `embed_url` of the viewer as it is saved,
 * which reloads when a save is done. A preview that follows the form as it is
 * edited would be a change to this component alone, and to nothing that holds it.
 *
 * The address comes from ARkid and is checked against the hosts the server
 * allows before it is ever set on a frame.
 */

/**
 * External dependencies
 */
import { useState } from '@wordpress/element';
import { Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { VIEWER_SANDBOX } from '../../shared/viewer-sandbox';
import { isAllowedEmbedUrl } from '../../shared/viewer-url';

/**
 * The title of the viewer's frame: "Name 3D viewer".
 *
 * @param {string} name The viewer's name, possibly empty.
 * @return {string} The title.
 */
function frameTitle(name) {
	return name
		? sprintf(
				/* translators: %s: product name */
				__('%s 3D viewer', 'arkid-catalogue-link'),
				name
			)
		: __('3D viewer', 'arkid-catalogue-link');
}

function Frame({ embedUrl, name }) {
	const [loaded, setLoaded] = useState(false);

	return (
		<>
			{loaded ? null : (
				<p
					className="arkid-catalogue-link__look-preview-status"
					role="status"
				>
					<Spinner />
					{__('Loading the viewer…', 'arkid-catalogue-link')}
				</p>
			)}
			<iframe
				className="arkid-catalogue-link__look-preview-frame"
				src={embedUrl}
				title={frameTitle(name)}
				// Not in the tab order. The dialog keeps the focus inside by catching
				// Tab, and a frame does not pass that on: tabbing out of the viewer
				// would reach the page behind. The viewer is shown to be looked at; its
				// own controls are for the mouse and the finger.
				tabIndex={-1}
				allow="xr-spatial-tracking"
				allowFullScreen
				// The saved viewer itself, so its links, downloads and buy button
				// need what they need on the storefront.
				sandbox={VIEWER_SANDBOX}
				referrerPolicy="strict-origin-when-cross-origin"
				onLoad={() => setLoaded(true)}
			/>
		</>
	);
}

/**
 * @param {Object} props
 * @param {string} props.embedUrl The address of the viewer.
 * @param {string} props.name     Names the viewer, for the frame's title.
 * @param {number} props.version  Changes when the viewer was saved: the frame is loaded again.
 */
export function LookPreview({ embedUrl, name, version }) {
	const allowed = isAllowedEmbedUrl(
		embedUrl,
		window.arkidCatalogueLinkAdmin?.allowedHosts
	);

	return (
		<section
			className="arkid-catalogue-link__look-preview"
			aria-labelledby="arkid-catalogue-link-look-preview-title"
		>
			<h3 id="arkid-catalogue-link-look-preview-title">
				{__('Preview', 'arkid-catalogue-link')}
			</h3>
			{allowed ? (
				<Frame key={version} embedUrl={embedUrl} name={name} />
			) : (
				<p className="description">
					{__(
						'This viewer cannot be previewed here.',
						'arkid-catalogue-link'
					)}
				</p>
			)}
			{allowed ? (
				<p className="description">
					{__(
						'The preview shows the viewer as it is saved.',
						'arkid-catalogue-link'
					)}
				</p>
			) : null}
		</section>
	);
}

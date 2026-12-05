<?php
/**
 * Frontend coordinator: wires the storefront subsystems.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

final class Setup {

	/**
	 * The dialog, the assets and the record of what was placed by hand are the
	 * block's and the shortcode's as well, so they are shared with them: two dialogs
	 * would be one id twice on the page.
	 */
	public function __construct(
		private readonly Options $options,
		private readonly Modal $modal,
		private readonly Assets $assets,
		private readonly ExplicitPlacements $placements
	) {}

	public function register(): void {
		$iframe   = new IframeFactory( $this->options );
		$consent  = new Consent( $this->options );
		$resolver = new EmbedResolver( $this->options );

		$renderer = new Renderer( $iframe, $consent, $this->modal, $resolver, $this->placements );
		$renderer->register();

		( new ClassicGalleryInjector( $iframe, $this->modal, $renderer ) )->register();
		( new BlockGalleryInjector( $iframe, $this->modal, $renderer ) )->register();
		$this->assets->register();
	}
}

<?php
/**
 * Frontend asset enqueue.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

use Arkid\CatalogueLink\Blocks\ProductViewerBlock;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class Assets {

	private const HANDLE = 'arkid-catalogue-link-storefront';

	/**
	 * Whether the script and style are enqueued, so that every caller may ask.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	public function __construct(
		private readonly Options $options,
		private readonly IframeFactory $iframe
	) {}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * `wp_enqueue_scripts`: load the assets for a page that is known to need them
	 * before its content renders.
	 */
	public function enqueue(): void {
		if ( $this->should_enqueue() ) {
			$this->load();
		}
	}

	/**
	 * Load the script and the style, once, and tell the script what it may open.
	 *
	 * A block or shortcode calls it as it renders, because `should_enqueue()` cannot
	 * see them where they matter most: a block in a block theme's template or
	 * template part is in no post's content, and a product loop on an archive page
	 * is not a product page. Without the localised list of hosts the script refuses
	 * every address, so a button there would do nothing.
	 */
	public function load(): void {
		if ( $this->loaded ) {
			return;
		}

		$script_path = 'build/storefront.js';
		$style_path  = 'build/storefront.css';
		$asset_path  = ARKID_CATALOGUE_LINK_PATH . 'build/storefront.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}
		$this->loaded = true;

		/** @var array{dependencies: array<int, non-empty-string>, version: string} $asset */
		$asset = require $asset_path;

		wp_enqueue_style(
			self::HANDLE,
			ARKID_CATALOGUE_LINK_URL . $style_path,
			array(),
			file_exists( ARKID_CATALOGUE_LINK_PATH . $style_path )
				? (string) filemtime( ARKID_CATALOGUE_LINK_PATH . $style_path )
				: ARKID_CATALOGUE_LINK_VERSION
		);

		wp_enqueue_script(
			self::HANDLE,
			ARKID_CATALOGUE_LINK_URL . $script_path,
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_localize_script(
			self::HANDLE,
			'arkidCatalogueLinkStorefront',
			array(
				'requireConsent' => $this->options->require_consent(),
				'consentType'    => 'marketing',
				// What the modal may load. The trigger's `data-embed-url` is page
				// content, not a trusted channel, so the script checks it against
				// this list before it becomes an iframe or a new window.
				'allowedHosts'   => $this->iframe->allowed_hosts(),
				'i18n'           => array(
					'closeViewer'       => __( 'Close 3D viewer', 'arkid-catalogue-link' ),
					/* translators: %s: product name. Accessible name of the 3D viewer in the modal. */
					'viewerTitle'       => __( '%s — 3D viewer', 'arkid-catalogue-link' ),
					'viewerTitleNoName' => __( '3D viewer', 'arkid-catalogue-link' ),
				),
			)
		);
	}

	private function should_enqueue(): bool {
		if ( function_exists( 'is_product' ) && is_product() ) {
			return true;
		}
		if ( function_exists( 'has_block' ) && ( has_block( 'arkid-catalogue-link/embed' ) || has_block( ProductViewerBlock::NAME ) ) ) {
			return true;
		}

		// Early, for the page whose own content has the shortcode, so that the style
		// is in the head. A shortcode anywhere else loads it as it renders.
		$post = get_post();
		return $post instanceof \WP_Post && has_shortcode( $post->post_content, ViewerShortcode::TAG );
	}
}

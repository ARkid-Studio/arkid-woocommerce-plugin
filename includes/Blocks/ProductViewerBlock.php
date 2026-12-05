<?php
/**
 * Server-rendered "ARkid product viewer" block: the viewer of the product being
 * displayed, wherever a template, a template part or a post puts it.
 *
 * Unlike the generic `arkid-catalogue-link/embed` block it picks no viewer: it
 * shows what the product it is rendered for has linked, from the snapshot the
 * product stores, so a page with it makes no API call. In the editor it is a
 * static placeholder, which asks nobody for anything either.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Blocks;

use Arkid\CatalogueLink\Frontend\ProductViewer;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class ProductViewerBlock {

	public const NAME = 'arkid-catalogue-link/product-viewer';

	public function __construct(
		private readonly ProductViewer $viewer,
		private readonly Options $options
	) {}

	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'add_editor_data' ) );
	}

	public function register_block(): void {
		register_block_type(
			ARKID_CATALOGUE_LINK_PATH . 'build/blocks/product-viewer',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * What the placeholder of the editor needs to look like the page: the text and
	 * the look of the button, as the settings have them.
	 */
	public function add_editor_data(): void {
		wp_add_inline_script(
			generate_block_asset_handle( self::NAME, 'editorScript' ),
			'window.arkidCatalogueLinkProductViewer = ' . wp_json_encode( $this->editor_data() ) . ';',
			'before'
		);
	}

	/**
	 * @return array{buttonText: string, buttonStyle: string}
	 */
	public function editor_data(): array {
		return array(
			'buttonText'  => $this->options->button_text(),
			'buttonStyle' => $this->options->button_style(),
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 * @param string               $content    The saved markup of the block; it has none.
	 * @param \WP_Block            $block      The block, with the post it is rendered for in its context.
	 */
	public function render( array $attributes, string $content, \WP_Block $block ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Part of the render callback's signature.
		$post_id = $block->context['postId'] ?? 0;
		$label   = $attributes['buttonText'] ?? '';

		return $this->viewer->render(
			$this->viewer->find_product( is_numeric( $post_id ) ? (int) $post_id : 0 ),
			ProductViewer::sanitize_mode( $attributes['mode'] ?? '' ),
			is_string( $label ) ? $label : '',
			// The block's own classes, styles and anchor, merged into the tag that carries
			// the viewer: the viewer itself, or the button.
			static fn( array $extra ): string => get_block_wrapper_attributes( $extra )
		);
	}
}

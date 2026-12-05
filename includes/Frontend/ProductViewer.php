<?php
/**
 * The viewer of a product, placed by hand: the ARkid product viewer block and the
 * `[arkid_viewer]` shortcode both render through this class.
 *
 * Like every position it shows what the product stores, so a page that has it
 * makes no API call, and it asks for the same consent. It differs in where it
 * stands: the block can be put in any template, template part or post, and the
 * shortcode in any classic content, so the position setting does not apply to it.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

defined( 'ABSPATH' ) || exit;

final class ProductViewer {

	/** The viewer itself, in the page. */
	public const MODE_INLINE = 'inline';

	/** A button that opens the viewer in the modal. */
	public const MODE_BUTTON = 'button';

	/** A button that scrolls to the next viewer on the page. It shows no viewer of its own. */
	public const MODE_SCROLL = 'scroll';

	public function __construct(
		private readonly IframeFactory $iframe,
		private readonly Consent $consent,
		private readonly Modal $modal,
		private readonly EmbedResolver $resolver,
		private readonly Assets $assets,
		private readonly ExplicitPlacements $placements
	) {}

	/**
	 * @return array<int, string>
	 */
	public static function modes(): array {
		return array( self::MODE_INLINE, self::MODE_BUTTON, self::MODE_SCROLL );
	}

	/**
	 * A mode as the markup or the shortcode gave it; anything unknown is the
	 * viewer itself, which is what a block saved before there were modes meant.
	 */
	public static function sanitize_mode( mixed $mode ): string {
		return is_string( $mode ) && in_array( $mode, self::modes(), true ) ? $mode : self::MODE_INLINE;
	}

	/**
	 * Whether a mode puts a viewer on the page, as against a button that only
	 * takes the visitor to one.
	 */
	public static function shows_viewer( string $mode ): bool {
		return self::MODE_SCROLL !== $mode;
	}

	/**
	 * The product to show a viewer for.
	 *
	 * @param int $product_id A product by its ID, or 0 for the one being displayed.
	 */
	public function find_product( int $product_id = 0 ): ?\WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		if ( $product_id > 0 ) {
			$found = wc_get_product( $product_id );
			return $found instanceof \WC_Product ? $found : null;
		}

		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		$found = wc_get_product( get_the_ID() );
		return $found instanceof \WC_Product ? $found : null;
	}

	/**
	 * The markup for a product, or '' when there is nothing to show: no consent, a
	 * product that is not for this visitor, or one with no viewer.
	 *
	 * @param \WC_Product|null                      $product    The product, if one was found.
	 * @param string                                $mode       One of `modes()`.
	 * @param string                                $label      The text of a button; empty for the one in the settings.
	 * @param callable(array<string, string>): string $attributes Makes the attributes of the outermost tag out of those the viewer needs on it. The block merges its own supports into them.
	 */
	public function render( ?\WC_Product $product, string $mode, string $label, callable $attributes ): string {
		if ( ! $this->consent->may_render() || null === $product || ! $this->may_show( $product ) ) {
			return '';
		}

		$context = $this->resolver->resolve( $product );
		if ( null === $context ) {
			return '';
		}

		$mode = self::sanitize_mode( $mode );
		$html = match ( $mode ) {
			self::MODE_BUTTON => $this->button( $context, $label, $attributes ),
			self::MODE_SCROLL => $this->scroll( $context, $label, $attributes ),
			default           => $this->inline( $context, $attributes ),
		};
		if ( '' === $html ) {
			return '';
		}

		// A block in a template renders before the page asks for its scripts, and one
		// in a product loop on a page that is not a product's own never is asked.
		$this->assets->load();
		if ( self::shows_viewer( $mode ) ) {
			$this->placements->note( $context->product_id );
		}

		return $html;
	}

	/**
	 * Whether this visitor may be shown the product: it is published (or they may
	 * read it) and, if it has a password, they have given it. A product is named by
	 * ID in a shortcode, so the page it is on does not vouch for it.
	 */
	private function may_show( \WC_Product $product ): bool {
		$id = $product->get_id();
		if ( 'publish' !== $product->get_status() && ! current_user_can( 'read_post', $id ) ) {
			return false;
		}

		return ! post_password_required( $id );
	}

	/**
	 * @param callable(array<string, string>): string $attributes
	 */
	private function inline( EmbedContext $context, callable $attributes ): string {
		$iframe = $this->iframe->build_iframe( $context->embed_url, $context->product_name );
		if ( '' === $iframe ) {
			return '';
		}

		return '<div ' . $attributes( array( 'class' => 'arkid-catalogue-link__embed arkid-catalogue-link__embed--product-viewer' ) ) . '>'
			. $iframe
			. $this->iframe->build_noscript_link( $context->embed_url, $context->product_name )
			. '</div>';
	}

	/**
	 * @param callable(array<string, string>): string $attributes
	 */
	private function button( EmbedContext $context, string $label, callable $attributes ): string {
		$trigger = $this->iframe->text_trigger_attributes( $context->embed_url, $context->product_name );
		if ( null === $trigger ) {
			return '';
		}

		$this->modal->ensure_rendered();

		return '<button ' . $attributes( $trigger ) . '>' . $this->iframe->trigger_content( $label ) . '</button>'
			. $this->iframe->build_noscript_link( $context->embed_url, $context->product_name );
	}

	/**
	 * @param callable(array<string, string>): string $attributes
	 */
	private function scroll( EmbedContext $context, string $label, callable $attributes ): string {
		// A button that takes the visitor to a viewer is of no use for a product whose
		// viewer may not be shown, however the page is built.
		if ( '' === $this->iframe->viewer_url( $context->embed_url ) ) {
			return '';
		}

		return '<button ' . $attributes( $this->iframe->scroll_trigger_attributes() ) . '>' . $this->iframe->trigger_content( $label ) . '</button>';
	}
}

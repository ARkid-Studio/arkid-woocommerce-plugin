<?php
/**
 * The `[arkid_viewer]` shortcode: the viewer of a product in classic content,
 * page builders and widgets, with the same renderer as the block.
 *
 *     [arkid_viewer]                         the viewer of the product being displayed
 *     [arkid_viewer product="123"]           the viewer of product 123
 *     [arkid_viewer mode="button"]           a button that opens it in the modal
 *     [arkid_viewer mode="scroll"]           a button that scrolls to the next viewer on the page
 *     [arkid_viewer mode="button" label="…"] the text of the button
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

defined( 'ABSPATH' ) || exit;

final class ViewerShortcode {

	public const TAG = 'arkid_viewer';

	public function __construct( private readonly ProductViewer $viewer ) {}

	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * @param array<string, string>|string $atts What the shortcode was given; a bare `[arkid_viewer]` gives an empty string.
	 */
	public function render( array|string $atts = array() ): string {
		// A feed has no use for an iframe, and the readers that show one drop it.
		if ( is_feed() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'product' => '',
				'mode'    => ProductViewer::MODE_INLINE,
				'label'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		// A product that was named and cannot be found is not the product being
		// displayed: a typo must not show another product's viewer.
		$product_id = absint( $atts['product'] );
		if ( '' !== trim( $atts['product'] ) && 0 === $product_id ) {
			return '';
		}

		return $this->viewer->render(
			$this->viewer->find_product( $product_id ),
			ProductViewer::sanitize_mode( $atts['mode'] ),
			sanitize_text_field( $atts['label'] ),
			static fn( array $attributes ): string => IframeFactory::attribute_string( $attributes )
		);
	}
}

<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Frontend\ProductViewer;
use Arkid\CatalogueLink\Settings\Options;

/**
 * A viewer placed by hand, with the block or the shortcode, and the five
 * positions: whichever fires, the product shows one viewer.
 */
final class HandPlacedViewerTest extends ProductViewerTestCase {

	private const BLOCK        = '<!-- wp:arkid-catalogue-link/product-viewer /-->';
	private const BLOCK_SCROLL = '<!-- wp:arkid-catalogue-link/product-viewer {"mode":"scroll"} /-->';

	/**
	 * Every position there is, and the hook of its own that shows it.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_positions(): array {
		return array(
			'above the product' => array( Options::POSITION_ABOVE_PRODUCT ),
			'below the product' => array( Options::POSITION_BELOW_PRODUCT ),
			'button only'       => array( Options::POSITION_BUTTON_ONLY ),
			'first image'       => array( Options::POSITION_FIRST_IMAGE ),
			'last image'        => array( Options::POSITION_LAST_IMAGE ),
		);
	}

	/**
	 * What a position shows for the product on display, by the hook it has, or ''.
	 */
	private function position_shows( string $position ): string {
		$renderer = $this->renderer();

		return match ( $position ) {
			Options::POSITION_ABOVE_PRODUCT => $this->render( array( $renderer, 'maybe_render_above' ) ),
			Options::POSITION_BELOW_PRODUCT => $this->render( array( $renderer, 'maybe_render_below' ) ),
			Options::POSITION_BUTTON_ONLY   => $this->render( array( $renderer, 'maybe_render_button_only' ) ),
			// The two gallery positions ask the renderer for their context, which is
			// what holds them back.
			default                         => null === $renderer->context_for_position( $position ) ? '' : 'a viewer',
		};
	}

	private function block_html( string $mode = ProductViewer::MODE_INLINE ): string {
		return $this->viewer()->render( $this->viewer()->find_product(), $mode, '', static fn( array $extra ): string => IframeFactory::attribute_string( $extra ) );
	}

	/**
	 * @dataProvider provide_positions
	 */
	public function test_a_position_shows_the_viewer_when_nothing_was_placed_by_hand( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', $position ) );

		$this->assertNotSame( '', $this->position_shows( $position ) );
	}

	/**
	 * The block rendered first, as it does in a template that the position's hook
	 * runs after.
	 *
	 * @dataProvider provide_positions
	 */
	public function test_a_position_stands_down_for_a_viewer_that_was_rendered_before_it( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', $position ) );

		$this->assertNotSame( '', $this->block_html() );

		$this->assertSame( '', $this->position_shows( $position ) );
	}

	/**
	 * The block comes later than the position's hook (above the product, the first
	 * image), which the record of what rendered cannot know: the template can.
	 *
	 * @dataProvider provide_positions
	 */
	public function test_a_position_stands_down_for_the_block_that_the_template_will_render_after_it( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', $position ) );
		$GLOBALS['_wp_current_template_content'] = '<!-- wp:group -->' . self::BLOCK . '<!-- /wp:group -->';

		$this->assertSame( '', $this->position_shows( $position ) );
	}

	/**
	 * The related products of a single product page may each have a button, and the
	 * product on display then still has the viewer that its position shows.
	 *
	 * @dataProvider provide_positions
	 */
	public function test_a_block_in_a_product_loop_of_the_template_leaves_the_position_of_the_product_on_display( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', $position ) );
		$GLOBALS['_wp_current_template_content'] = '<!-- wp:woocommerce/related-products --><!-- wp:woocommerce/product-template -->'
			. '<!-- wp:arkid-catalogue-link/product-viewer {"mode":"button"} /-->'
			. '<!-- /wp:woocommerce/product-template --><!-- /wp:woocommerce/related-products -->';

		$this->assertNotSame( '', $this->position_shows( $position ) );
	}

	/**
	 * @dataProvider provide_positions
	 */
	public function test_a_position_stands_down_for_the_shortcode_in_the_description( string $position ): void {
		$product_id = $this->make_product_with_embed( 'abc-123', $position );
		wp_update_post(
			array(
				'ID'           => $product_id,
				'post_content' => 'Have a look: [arkid_viewer mode="button"]',
			)
		);
		$this->display( $product_id );

		$this->assertSame( '', $this->position_shows( $position ) );
	}

	/**
	 * @dataProvider provide_positions
	 */
	public function test_a_scroll_button_does_not_take_the_place_of_a_position( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', $position ) );
		$GLOBALS['_wp_current_template_content'] = self::BLOCK_SCROLL;

		$this->assertNotSame( '', $this->block_html( ProductViewer::MODE_SCROLL ) );

		$this->assertNotSame( '', $this->position_shows( $position ), 'The button has to have a viewer to scroll to.' );
	}

	/**
	 * The reason for the latch to be per product: a loop of related products shows
	 * the viewer of each, and a block in one card must not take the viewer of the next.
	 */
	public function test_only_the_product_that_has_the_block_loses_its_position(): void {
		$with    = $this->make_product_with_embed( 'abc-123', Options::POSITION_ABOVE_PRODUCT );
		$without = $this->make_product_with_embed( 'zzz-999', Options::POSITION_ABOVE_PRODUCT, 'https://catalogue.arkid.app/e/zzz-999' );

		$this->display( $with );
		$this->block_html();
		$this->assertSame( '', $this->position_shows( Options::POSITION_ABOVE_PRODUCT ) );

		$this->display( $without );
		$this->assertStringContainsString( '/e/zzz-999', $this->position_shows( Options::POSITION_ABOVE_PRODUCT ) );
	}

	// ---- The position "None" ---------------------------------------------------

	/**
	 * @dataProvider provide_positions
	 */
	public function test_the_position_none_shows_nothing_at_any_position( string $position ): void {
		$this->display( $this->make_product_with_embed( 'abc-123', Options::POSITION_NONE ) );

		$this->assertSame( '', $this->position_shows( $position ) );
	}

	/**
	 * @dataProvider provide_positions
	 */
	public function test_none_as_the_default_leaves_the_products_without_a_position_of_their_own_to_the_block( string $position ): void {
		update_option( Options::OPTION_KEY, array( 'default_position' => Options::POSITION_NONE ) );
		$this->display( $this->make_product_with_embed() );

		$this->assertSame( '', $this->position_shows( $position ) );
	}

	public function test_a_product_with_a_position_of_its_own_keeps_it_under_a_default_of_none(): void {
		update_option( Options::OPTION_KEY, array( 'default_position' => Options::POSITION_NONE ) );
		$this->display( $this->make_product_with_embed( 'abc-123', Options::POSITION_ABOVE_PRODUCT ) );

		$this->assertNotSame( '', $this->position_shows( Options::POSITION_ABOVE_PRODUCT ) );
	}

	public function test_the_block_shows_the_viewer_whatever_the_position_says(): void {
		foreach ( array( Options::POSITION_NONE, Options::POSITION_BUTTON_ONLY, Options::POSITION_FIRST_IMAGE ) as $position ) {
			$this->display( $this->make_product_with_embed( 'abc-123', $position ) );

			$this->assertStringContainsString( '<iframe', $this->block_html(), $position );
		}
	}
}

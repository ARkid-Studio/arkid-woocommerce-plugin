<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Blocks;

use Arkid\CatalogueLink\Blocks\ProductViewerBlock;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\Frontend\ProductViewerTestCase;

/**
 * The block as WordPress renders it: its context, and the supports that style it.
 */
final class ProductViewerBlockTest extends ProductViewerTestCase {

	/** The block type that was registered before the test, if the plugin was built. */
	private ?\WP_Block_Type $original = null;

	public function set_up(): void {
		parent::set_up();

		// The block is registered from `build/`, which a checkout without `npm run
		// build` does not have, and with the plugin's own services, which the test
		// cannot reach. Register it again from the block.json of the source and
		// this test's services; what the block declares is what is tested.
		$registry       = \WP_Block_Type_Registry::get_instance();
		$this->original = $registry->get_registered( ProductViewerBlock::NAME );
		if ( null !== $this->original ) {
			$registry->unregister( ProductViewerBlock::NAME );
		}

		$json = json_decode( (string) file_get_contents( ARKID_CATALOGUE_LINK_PATH . 'src/blocks/product-viewer/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertIsArray( $json );

		register_block_type(
			ProductViewerBlock::NAME,
			array(
				'attributes'      => $json['attributes'],
				'supports'        => $json['supports'],
				'uses_context'    => $json['usesContext'],
				'render_callback' => array( new ProductViewerBlock( $this->viewer(), new Options() ), 'render' ),
			)
		);
	}

	public function tear_down(): void {
		$registry = \WP_Block_Type_Registry::get_instance();
		$registry->unregister( ProductViewerBlock::NAME );
		if ( null !== $this->original ) {
			$registry->register( $this->original );
		}

		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	private function block( array $attributes = array() ): string {
		return render_block(
			array(
				'blockName'    => ProductViewerBlock::NAME,
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	private function block_with_context( array $attributes, int $post_id ): string {
		$block = new \WP_Block(
			array(
				'blockName'    => ProductViewerBlock::NAME,
				'attrs'        => $attributes,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'postId' => $post_id )
		);

		return $block->render();
	}

	public function test_the_block_shows_the_viewer_of_the_product_that_the_page_is_about(): void {
		$this->display( $this->make_product_with_embed() );

		$html = $this->block();

		$this->assertStringContainsString( '<div class="arkid-catalogue-link__embed arkid-catalogue-link__embed--product-viewer wp-block-arkid-catalogue-link-product-viewer">', $html );
		$this->assertStringContainsString( 'https://catalogue.arkid.app/e/abc-123?source=woocommerce', $html );
		$this->assertSame( array(), $this->http_calls );
	}

	/**
	 * A block in a product loop is rendered for each product in turn, and the loop
	 * gives it the product as context.
	 */
	public function test_the_product_of_the_context_beats_the_one_that_the_page_is_about(): void {
		$page_product  = $this->make_product_with_embed( 'page-111', '', 'https://catalogue.arkid.app/e/page-111' );
		$loop_product  = $this->make_product_with_embed( 'loop-222', '', 'https://catalogue.arkid.app/e/loop-222' );
		$this->display( $page_product );

		$html = $this->block_with_context( array(), $loop_product );

		$this->assertStringContainsString( '/e/loop-222', $html );
		$this->assertStringNotContainsString( '/e/page-111', $html );
	}

	public function test_a_page_that_is_not_a_product_shows_nothing(): void {
		$page = (int) self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertSame( '', $this->block_with_context( array(), $page ) );
	}

	public function test_the_block_shows_nothing_without_consent(): void {
		$this->display( $this->make_product_with_embed() );
		$this->require_consent();

		$this->assertSame( '', $this->block() );
		$this->assertSame( '', $this->block( array( 'mode' => 'button' ) ) );
		$this->assertSame( '', $this->block( array( 'mode' => 'scroll' ) ) );
	}

	/**
	 * The button is the block's root element, which is what lets WordPress's own
	 * supports (colour, typography, spacing, border, alignment, an anchor) style it.
	 */
	public function test_the_supports_of_the_block_land_on_the_button(): void {
		$this->display( $this->make_product_with_embed() );

		$html = $this->block(
			array(
				'mode'            => 'button',
				'buttonText'      => 'Take a look',
				'align'           => 'center',
				'anchor'          => 'see-it',
				'backgroundColor' => 'vivid-red',
				'fontSize'        => 'large',
				'style'           => array(
					'border'  => array(
						'radius' => '24px',
						'width'  => '2px',
					),
					'spacing' => array(
						'padding' => array(
							'top' => '20px',
						),
					),
				),
			)
		);

		preg_match( '/^<button[^>]*>/', $html, $tag );
		$button = $tag[0] ?? '';

		$this->assertSame( 1, substr_count( $button, 'class=' ) );
		$this->assertStringContainsString( 'arkid-catalogue-link__trigger--standalone', $button );
		$this->assertStringContainsString( 'wp-block-arkid-catalogue-link-product-viewer', $button );
		$this->assertStringContainsString( 'aligncenter', $button );
		$this->assertStringContainsString( 'has-vivid-red-background-color', $button );
		$this->assertStringContainsString( 'has-large-font-size', $button );
		$this->assertStringContainsString( 'border-radius:24px', $button );
		$this->assertStringContainsString( 'border-width:2px', $button );
		$this->assertStringContainsString( 'padding-top:20px', $button );
		$this->assertStringContainsString( 'id="see-it"', $button );
		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $button );
		$this->assertStringContainsString( '>Take a look<', $html );
	}

	public function test_the_supports_of_the_block_land_on_the_viewer_in_inline_mode(): void {
		$this->display( $this->make_product_with_embed() );

		$html = $this->block(
			array(
				'align' => 'wide',
				'style' => array(
					'spacing' => array(
						'margin' => array(
							'top' => '3rem',
						),
					),
				),
			)
		);

		preg_match( '/^<div[^>]*>/', $html, $tag );
		$this->assertStringContainsString( 'alignwide', $tag[0] ?? '' );
		$this->assertStringContainsString( 'margin-top:3rem', $tag[0] ?? '' );
		$this->assertStringContainsString( '<iframe', $html );
	}

	public function test_a_scroll_button_is_the_root_of_the_block_too_and_waits_hidden(): void {
		$this->display( $this->make_product_with_embed() );

		$html = $this->block(
			array(
				'mode'  => 'scroll',
				'align' => 'right',
			)
		);

		preg_match( '/^<button[^>]*>/', $html, $tag );
		$button = $tag[0] ?? '';

		$this->assertStringContainsString( 'arkid-catalogue-link__scroll', $button );
		$this->assertStringContainsString( 'wp-block-arkid-catalogue-link-product-viewer', $button );
		$this->assertStringContainsString( 'alignright', $button );
		$this->assertStringContainsString( 'hidden="hidden"', $button );
		$this->assertStringNotContainsString( 'data-embed-url', $html );
	}

	public function test_a_button_without_text_of_its_own_says_what_the_settings_say(): void {
		update_option( Options::OPTION_KEY, array( 'button_text' => 'Show in 3D' ) );
		$this->display( $this->make_product_with_embed() );

		$this->assertStringContainsString( '>Show in 3D<', $this->block( array( 'mode' => 'button' ) ) );
	}

	public function test_a_block_saved_with_a_mode_that_does_not_exist_is_the_viewer(): void {
		$this->display( $this->make_product_with_embed() );

		$this->assertStringContainsString( '<iframe', $this->block( array( 'mode' => 'carousel' ) ) );
	}

	/**
	 * The editor's placeholder shows what the visitor will see, which needs the
	 * settings that decide it.
	 */
	public function test_the_editor_is_told_the_text_and_the_style_of_the_button(): void {
		update_option(
			Options::OPTION_KEY,
			array(
				'button_text'  => 'Show in 3D',
				'button_style' => Options::BUTTON_STYLE_THEME,
			)
		);

		$this->assertSame(
			array(
				'buttonText'  => 'Show in 3D',
				'buttonStyle' => 'theme',
			),
			( new ProductViewerBlock( $this->viewer(), new Options() ) )->editor_data()
		);
	}

	/**
	 * The settings reach the editor as a script that runs before the block's own,
	 * on the handle WordPress gave that script. A handle that does not exist takes
	 * the data in silently, and the placeholder then shows the plugin's defaults.
	 */
	public function test_the_editor_gets_the_settings_before_the_script_of_the_block(): void {
		update_option( Options::OPTION_KEY, array( 'button_text' => 'Show in 3D' ) );
		$handle     = generate_block_asset_handle( ProductViewerBlock::NAME, 'editorScript' );
		$registered = ! wp_script_is( $handle, 'registered' );
		if ( $registered ) {
			// A checkout without `npm run build` has no editor script to hang it on.
			wp_register_script( $handle, false );
		}

		( new ProductViewerBlock( $this->viewer(), new Options() ) )->add_editor_data();

		$before = wp_scripts()->get_data( $handle, 'before' );
		if ( $registered ) {
			wp_deregister_script( $handle );
		}

		$this->assertIsArray( $before );
		$this->assertStringContainsString( 'window.arkidCatalogueLinkProductViewer = {"buttonText":"Show in 3D","buttonStyle":"outline"};', implode( "\n", $before ) );
	}

	public function test_the_block_declares_what_the_template_gives_it(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( ProductViewerBlock::NAME );

		$this->assertInstanceOf( \WP_Block_Type::class, $type );
		$this->assertContains( 'postId', $type->uses_context );
		$this->assertArrayHasKey( 'mode', $type->attributes );
		$this->assertArrayHasKey( 'buttonText', $type->attributes );
	}
}

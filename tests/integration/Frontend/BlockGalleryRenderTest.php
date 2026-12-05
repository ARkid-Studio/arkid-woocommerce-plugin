<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Frontend\BlockGalleryInjector;
use Arkid\CatalogueLink\Frontend\Consent;
use Arkid\CatalogueLink\Frontend\EmbedResolver;
use Arkid\CatalogueLink\Frontend\ExplicitPlacements;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Frontend\Modal;
use Arkid\CatalogueLink\Frontend\Renderer;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

/**
 * WooCommerce's own `woocommerce/product-gallery` block, rendered through the
 * plugin's filters.
 *
 * BlockGalleryStateTest hands the injector a wrapper of its own making. This test
 * renders the block of the WooCommerce that the leg installs, so that what
 * docs/architecture.md says about the block gallery ("The block gallery needs
 * WooCommerce 10.9") is held to the markup WooCommerce makes: the slide is in the
 * list on every release, and the state update has something to change from
 * WooCommerce 9.9, the first release whose wrapper has `imageData`. What a browser
 * does with the slide is not seen here; the notes give that, release by release.
 */
final class BlockGalleryRenderTest extends TestCase {

	/**
	 * The first WooCommerce release whose gallery wrapper has `imageData`.
	 */
	private const FIRST_RELEASE_WITH_IMAGE_DATA = '9.9.0';

	/**
	 * @dataProvider positions
	 */
	public function test_the_slide_is_in_the_list_and_in_the_state_where_the_wrapper_has_one( string $position ): void {
		$ids = $this->render_the_gallery( $position );

		$this->assertStringContainsString( 'data-image-id="' . BlockGalleryInjector::SENTINEL_ID . '"', $ids['markup'], 'The slide is in the list of large images on every release.' );

		if ( ! version_compare( WC_VERSION, self::FIRST_RELEASE_WITH_IMAGE_DATA, '>=' ) ) {
			$this->assertNull( $ids['image_data'], 'WooCommerce ' . WC_VERSION . ' has no imageData in the wrapper, so the state is left as it is.' );
			return;
		}

		$this->assertIsArray( $ids['image_data'], 'The wrapper of WooCommerce ' . WC_VERSION . ' has imageData.' );
		$this->assertCount( 3, $ids['image_data'], 'Two images and the slide.' );
		$slide = Options::POSITION_FIRST_IMAGE === $position ? 0 : 2;
		$this->assertSame( BlockGalleryInjector::SENTINEL_ID, $ids['image_data'][ $slide ], 'The slide stands where the position puts it.' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function positions(): array {
		return array(
			'first image' => array( Options::POSITION_FIRST_IMAGE ),
			'last image'  => array( Options::POSITION_LAST_IMAGE ),
		);
	}

	/**
	 * Renders the gallery of a product with two images and a viewer.
	 *
	 * @return array{markup: string, image_data: array<int, mixed>|null} The markup, and the `imageData` of the wrapper, or null where it has none.
	 */
	private function render_the_gallery( string $position ): array {
		$options  = new Options();
		$renderer = new Renderer( new IframeFactory( $options ), new Consent( $options ), new Modal(), new EmbedResolver( $options ), new ExplicitPlacements() );
		( new BlockGalleryInjector( new IframeFactory( $options ), new Modal(), $renderer ) )->register();

		$product_id = $this->make_product_with_embed( 'abc-123', $position );
		$images     = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$images[] = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $product_id );
		}
		update_post_meta( $product_id, '_thumbnail_id', $images[0] );
		update_post_meta( $product_id, '_product_image_gallery', (string) $images[1] );

		$GLOBALS['post']    = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['product'] = wc_get_product( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );

		add_filter(
			'render_block_context',
			static function ( $context ) use ( $product_id ) {
				$context['postId'] = $product_id;
				return $context;
			}
		);

		// The gallery of tests/e2e/fixtures/single-product-block-gallery.html. The
		// product-image inner block is what the large-image block builds its list from.
		$template = '<!-- wp:woocommerce/product-gallery --><div class="wp-block-woocommerce-product-gallery">'
			. '<!-- wp:woocommerce/product-gallery-large-image --><div class="wp-block-woocommerce-product-gallery-large-image">'
			. '<!-- wp:woocommerce/product-image {"showProductLink":false} /-->'
			. '<!-- wp:woocommerce/product-gallery-large-image-next-previous /-->'
			. '</div><!-- /wp:woocommerce/product-gallery-large-image -->'
			. '<!-- wp:woocommerce/product-gallery-thumbnails /-->'
			. '</div><!-- /wp:woocommerce/product-gallery -->';

		$markup = '';
		foreach ( parse_blocks( $template ) as $block ) {
			$markup .= render_block( $block );
		}

		$image_data = null;
		$processor  = new \WP_HTML_Tag_Processor( $markup );
		while ( $processor->next_tag() ) {
			$context = $processor->get_attribute( 'data-wp-context' );
			if ( ! is_string( $context ) ) {
				continue;
			}
			$decoded = json_decode( $context, true );
			if ( is_array( $decoded ) && isset( $decoded['imageData'] ) && is_array( $decoded['imageData'] ) ) {
				$image_data = array_values( $decoded['imageData'] );
				break;
			}
		}

		return array(
			'markup'     => $markup,
			'image_data' => $image_data,
		);
	}
}

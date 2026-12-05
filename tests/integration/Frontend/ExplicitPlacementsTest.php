<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Blocks\ProductViewerBlock;
use Arkid\CatalogueLink\Frontend\ExplicitPlacements;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

/**
 * What tells a viewer placed by hand from a position, before and after it renders.
 */
final class ExplicitPlacementsTest extends TestCase {

	private const BLOCK        = '<!-- wp:arkid-catalogue-link/product-viewer /-->';
	private const BLOCK_BUTTON = '<!-- wp:arkid-catalogue-link/product-viewer {"mode":"button"} /-->';
	private const BLOCK_SCROLL = '<!-- wp:arkid-catalogue-link/product-viewer {"mode":"scroll"} /-->';

	public function tear_down(): void {
		unset( $GLOBALS['_wp_current_template_content'] );
		remove_all_filters( 'get_block_template' );
		unregister_block_pattern( 'arkid-test/viewer' );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $post
	 */
	private function product( array $post = array() ): int {
		return (int) self::factory()->post->create( array_merge( array( 'post_type' => 'product' ), $post ) );
	}

	public function test_a_product_has_nothing_placed_by_hand_until_something_is(): void {
		$product_id = $this->product();

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $product_id ) );
	}

	public function test_a_viewer_that_was_rendered_covers_its_product_only(): void {
		$placements = new ExplicitPlacements();
		$first      = $this->product();
		$second     = $this->product();

		$placements->note( $first );

		$this->assertTrue( $placements->covers( $first ) );
		$this->assertFalse( $placements->covers( $second ) );
	}

	// ---- The product's own description ----------------------------------------

	public function test_the_block_in_the_description_covers_the_product(): void {
		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => "<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->\n" . self::BLOCK ) ) ) );
		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => self::BLOCK_BUTTON ) ) ) );
	}

	public function test_a_block_nested_in_a_group_covers_the_product(): void {
		$content = "<!-- wp:group -->\n<div class=\"wp-block-group\">" . self::BLOCK . "</div>\n<!-- /wp:group -->";

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => $content ) ) ) );
	}

	/**
	 * A button that scrolls to a viewer needs another one to go to, so it never
	 * takes the place of a position.
	 */
	public function test_a_scroll_button_does_not_cover_the_product(): void {
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => self::BLOCK_SCROLL ) ) ) );
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => '[arkid_viewer mode="scroll"]' ) ) ) );
	}

	public function test_the_shortcode_in_the_description_or_the_short_description_covers_the_product(): void {
		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => 'Look: [arkid_viewer]' ) ) ) );
		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_excerpt' => '[arkid_viewer mode="button"]' ) ) ) );
	}

	public function test_a_shortcode_that_names_another_product_covers_that_product_only(): void {
		$other = $this->product();
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => '[arkid_viewer product="' . $other . '"]' ) ) ) );

		$product_id = $this->product();
		wp_update_post(
			array(
				'ID'           => $product_id,
				'post_content' => '[arkid_viewer product="' . $product_id . '"]',
			)
		);
		$this->assertTrue( ( new ExplicitPlacements() )->covers( $product_id ) );
	}

	public function test_a_shortcode_written_out_is_not_used(): void {
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => 'Type [[arkid_viewer]] to show it.' ) ) ) );
	}

	public function test_text_that_only_mentions_the_block_does_not_cover_the_product(): void {
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product( array( 'post_content' => 'Use the arkid-catalogue-link/product-viewer block.' ) ) ) );
	}

	// ---- The template of a block theme ----------------------------------------

	private function template( string $markup ): void {
		$GLOBALS['_wp_current_template_content'] = $markup;
	}

	public function test_the_block_in_the_template_covers_every_product_of_the_page(): void {
		$product_id = $this->product();
		$this->template( '<!-- wp:group --><div class="wp-block-group">' . self::BLOCK . '</div><!-- /wp:group -->' );

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $product_id ) );
	}

	/**
	 * A loop (the related products of a single product page, a Product Collection)
	 * shows the block once for each of its own products, so the block in it is
	 * not a viewer for the product on display, and that product keeps its position.
	 */
	public function test_the_block_in_a_product_loop_does_not_cover_the_product_on_display(): void {
		$product_id = $this->product();

		$this->template( '<!-- wp:woocommerce/related-products --><!-- wp:woocommerce/product-template -->' . self::BLOCK_BUTTON . '<!-- /wp:woocommerce/product-template --><!-- /wp:woocommerce/related-products -->' );
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $product_id ), 'Product Collection loop.' );

		$this->template( '<!-- wp:query --><!-- wp:post-template --><!-- wp:group -->' . self::BLOCK . '<!-- /wp:group --><!-- /wp:post-template --><!-- /wp:query -->' );
		$this->assertFalse( ( new ExplicitPlacements() )->covers( $product_id ), 'Query Loop, with the block in a group.' );
	}

	public function test_the_block_beside_a_product_loop_covers_the_product_on_display(): void {
		$this->template( '<!-- wp:woocommerce/product-template -->' . self::BLOCK_BUTTON . '<!-- /wp:woocommerce/product-template -->' . self::BLOCK );

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_a_product_loop_in_a_template_part_is_not_a_viewer_of_the_product_on_display_either(): void {
		$this->template_part( 'related', '<!-- wp:woocommerce/product-template -->' . self::BLOCK_BUTTON . '<!-- /wp:woocommerce/product-template -->' );
		$this->template( '<!-- wp:template-part {"slug":"related"} /-->' );

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_a_template_without_the_block_covers_nothing(): void {
		$this->template( '<!-- wp:post-title /-->' );

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_the_answer_follows_the_template_it_was_asked_about(): void {
		$placements = new ExplicitPlacements();
		$product_id = $this->product();

		$this->template( self::BLOCK );
		$this->assertTrue( $placements->covers( $product_id ) );

		$this->template( '<!-- wp:post-title /-->' );
		$this->assertFalse( $placements->covers( $product_id ), 'Another template, another answer.' );
	}

	private function template_part( string $slug, string $content ): void {
		add_filter(
			'get_block_template',
			static function ( $template, string $id, string $type ) use ( $slug, $content ) {
				if ( 'wp_template_part' !== $type || ! str_ends_with( $id, '//' . $slug ) ) {
					return $template;
				}

				$part          = new \WP_Block_Template();
				$part->id      = $id;
				$part->slug    = $slug;
				$part->content = $content;
				return $part;
			},
			10,
			3
		);
	}

	public function test_the_block_in_a_template_part_covers_the_product(): void {
		$this->template_part( 'product-extras', '<!-- wp:group -->' . self::BLOCK . '<!-- /wp:group -->' );
		$this->template( '<!-- wp:group --><!-- wp:template-part {"slug":"product-extras","theme":"twentytwentyfive"} /--><!-- /wp:group -->' );

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_a_template_part_without_the_block_covers_nothing(): void {
		$this->template_part( 'header', '<!-- wp:site-title /-->' );
		$this->template( '<!-- wp:template-part {"slug":"header"} /-->' );

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	/**
	 * Two parts that include each other must not send the scan round forever.
	 */
	public function test_template_parts_that_include_each_other_end(): void {
		$this->template_part( 'a', '<!-- wp:template-part {"slug":"b"} /-->' );
		$this->template_part( 'b', '<!-- wp:template-part {"slug":"a"} /-->' );
		$this->template( '<!-- wp:template-part {"slug":"a"} /-->' );

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_the_block_in_a_synced_pattern_covers_the_product(): void {
		$pattern = (int) self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => self::BLOCK_BUTTON,
			)
		);
		$this->template( '<!-- wp:block {"ref":' . $pattern . '} /-->' );

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_a_post_that_is_not_a_synced_pattern_is_not_followed(): void {
		$page = (int) self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => self::BLOCK,
			)
		);
		$this->template( '<!-- wp:block {"ref":' . $page . '} /-->' );

		$this->assertFalse( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_the_block_in_a_registered_pattern_covers_the_product(): void {
		register_block_pattern(
			'arkid-test/viewer',
			array(
				'title'   => 'A viewer',
				'content' => self::BLOCK,
			)
		);
		$this->template( '<!-- wp:pattern {"slug":"arkid-test/viewer"} /-->' );

		$this->assertTrue( ( new ExplicitPlacements() )->covers( $this->product() ) );
	}

	public function test_the_name_of_the_block_is_the_one_that_is_registered(): void {
		$this->assertSame( 'arkid-catalogue-link/product-viewer', ProductViewerBlock::NAME );
	}
}

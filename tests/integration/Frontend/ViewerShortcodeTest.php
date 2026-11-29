<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Frontend\ViewerShortcode;
use Arkid\CatalogueLink\Settings\Options;

final class ViewerShortcodeTest extends ProductViewerTestCase {

	public function set_up(): void {
		parent::set_up();

		// The plugin's own registration has its own services; this test's are the
		// ones whose state it can read.
		remove_shortcode( ViewerShortcode::TAG );
		( new ViewerShortcode( $this->viewer() ) )->register();
	}

	public function tear_down(): void {
		$this->go_to( '/' );
		parent::tear_down();
	}

	public function test_the_shortcode_is_the_viewer_of_the_product_that_the_page_is_about(): void {
		$this->display( $this->make_product_with_embed() );

		$html = do_shortcode( '[arkid_viewer]' );

		$this->assertStringContainsString( 'class="arkid-catalogue-link__embed arkid-catalogue-link__embed--product-viewer"', $html );
		$this->assertStringContainsString( 'src="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $html );
		$this->assertSame( array(), $this->http_calls );
	}

	public function test_a_product_can_be_named(): void {
		$named = $this->make_product_with_embed( 'zzz-999', '', 'https://catalogue.arkid.app/e/zzz-999' );
		$this->display( $this->make_product_with_embed() );

		$html = do_shortcode( '[arkid_viewer product="' . $named . '"]' );

		$this->assertStringContainsString( '/e/zzz-999', $html );
		$this->assertStringNotContainsString( '/e/abc-123', $html );
	}

	/**
	 * @dataProvider provide_products_that_cannot_be_named
	 */
	public function test_a_product_that_cannot_be_found_is_not_the_one_being_displayed( string $product ): void {
		$this->display( $this->make_product_with_embed() );

		$this->assertSame( '', do_shortcode( '[arkid_viewer product="' . $product . '"]' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_products_that_cannot_be_named(): array {
		return array(
			'a typo'          => array( 'abc' ),
			'one that is not' => array( '987654321' ),
			'zero'            => array( '0' ),
		);
	}

	public function test_a_button_takes_the_mode_and_a_text(): void {
		$this->display( $this->make_product_with_embed() );

		$html = do_shortcode( '[arkid_viewer mode="button" label="Try it at home"]' );

		$this->assertStringStartsWith( '<button type="button" class="arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone"', $html );
		$this->assertStringContainsString( '>Try it at home<', $html );
		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $html );
	}

	public function test_a_scroll_button_is_printed_hidden(): void {
		$this->display( $this->make_product_with_embed() );

		$this->assertStringContainsString( 'class="arkid-catalogue-link__scroll" hidden="hidden"', do_shortcode( '[arkid_viewer mode="scroll"]' ) );
	}

	public function test_the_text_of_a_button_cannot_break_out_of_it(): void {
		$this->display( $this->make_product_with_embed() );

		$html = do_shortcode( '[arkid_viewer mode="button" label="<script>alert(1)</script>"]' );

		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_a_product_name_cannot_break_out_of_the_button_either(): void {
		global $wpdb;

		$product_id = $this->make_product_with_embed();
		// As an import or a site that lets editors post markup would leave it: WordPress
		// filters the title of a post as it is saved, and not every way to save goes through it.
		$wpdb->update( $wpdb->posts, array( 'post_title' => '"><img src=x onerror=alert(1)>' ), array( 'ID' => $product_id ) );
		clean_post_cache( $product_id );
		$this->display( $product_id );

		$html = do_shortcode( '[arkid_viewer mode="button"]' );

		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( 'data-product-name="&quot;&gt;&lt;img', $html );
	}

	public function test_an_unknown_mode_is_the_viewer(): void {
		$this->display( $this->make_product_with_embed() );

		$this->assertStringContainsString( '<iframe', do_shortcode( '[arkid_viewer mode="carousel"]' ) );
	}

	/**
	 * The reviewers' blocker, for the shortcode this time.
	 *
	 * @dataProvider provide_modes
	 */
	public function test_the_shortcode_shows_nothing_without_consent( string $mode ): void {
		$this->display( $this->make_product_with_embed() );
		$this->require_consent();

		$this->assertSame( '', do_shortcode( '[arkid_viewer mode="' . $mode . '"]' ) );
		$this->assertFalse( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_modes(): array {
		return array(
			'the viewer'    => array( 'inline' ),
			'a button'      => array( 'button' ),
			'scroll button' => array( 'scroll' ),
		);
	}

	public function test_the_shortcode_is_shown_again_when_consent_is_not_asked_for(): void {
		$this->display( $this->make_product_with_embed() );
		update_option( Options::OPTION_KEY, array( 'require_consent' => 'no' ) );

		$this->assertStringContainsString( '<iframe', do_shortcode( '[arkid_viewer]' ) );
	}

	public function test_a_feed_has_no_use_for_it(): void {
		$this->display( $this->make_product_with_embed() );
		$this->go_to( home_url( '/?feed=rss2' ) );
		$this->assertTrue( is_feed() );

		$this->assertSame( '', do_shortcode( '[arkid_viewer]' ) );
	}

	public function test_the_script_comes_with_the_shortcode(): void {
		$this->display( $this->make_product_with_embed() );

		do_shortcode( '[arkid_viewer mode="button"]' );

		$this->assertTrue( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( '"allowedHosts":["catalogue.arkid.app"]', $this->storefront_data() );
	}

	public function test_the_plugin_registers_the_shortcode(): void {
		remove_shortcode( ViewerShortcode::TAG );
		$this->assertFalse( shortcode_exists( ViewerShortcode::TAG ) );

		( new ViewerShortcode( $this->viewer() ) )->register();

		$this->assertTrue( shortcode_exists( 'arkid_viewer' ) );
	}
}

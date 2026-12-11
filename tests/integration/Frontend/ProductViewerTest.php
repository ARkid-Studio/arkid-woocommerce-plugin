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
 * What the block and the shortcode both show: the viewer of a product, as a
 * viewer, a button that opens it or a button that scrolls to it.
 */
final class ProductViewerTest extends ProductViewerTestCase {

	/**
	 * What the shortcode does with the attributes: print them.
	 */
	private function attributes(): \Closure {
		return static fn( array $extra ): string => IframeFactory::attribute_string( $extra );
	}

	private function markup( string $mode = ProductViewer::MODE_INLINE, ?\WC_Product $product = null, string $label = '' ): string {
		$product ??= wc_get_product( $this->make_product_with_embed() );

		return $this->viewer()->render( $product, $mode, $label, $this->attributes() );
	}

	public function test_the_viewer_itself_is_an_iframe_of_the_catalogue_with_a_link_for_those_without_scripts(): void {
		$html = $this->markup();

		$this->assertStringContainsString( 'class="arkid-catalogue-link__embed arkid-catalogue-link__embed--product-viewer"', $html );
		$this->assertStringContainsString( '<iframe class="arkid-catalogue-link__viewer" src="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $html );
		$this->assertStringContainsString( '<noscript><a href="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $html );
		$this->assertSame( array(), $this->http_calls, 'A page with a viewer asks ARkid for nothing.' );
	}

	public function test_a_button_opens_the_modal_and_the_page_gets_one_dialog_however_many_there_are(): void {
		$product = wc_get_product( $this->make_product_with_embed() );
		$viewer  = $this->viewer();

		$first  = $viewer->render( $product, ProductViewer::MODE_BUTTON, '', $this->attributes() );
		$second = $viewer->render( $product, ProductViewer::MODE_BUTTON, 'Look at it', $this->attributes() );

		$this->assertStringStartsWith( '<button type="button" class="arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone"', $first );
		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/e/abc-123?source=woocommerce"', $first );
		$this->assertStringContainsString( 'aria-controls="arkid-catalogue-link__dialog"', $first );
		$this->assertStringContainsString( '>See in 3D &amp; AR<', $first );
		$this->assertStringContainsString( '>Look at it<', $second );
		$this->assertSame( 100, has_action( 'wp_footer', array( $this->modal, 'render' ) ), 'The dialog is printed with the footer, once.' );

		$dialogs = $this->render( array( $this->modal, 'render' ) );
		$this->assertSame( 1, substr_count( $dialogs, '<dialog' ) );
	}

	public function test_a_scroll_button_is_hidden_until_the_script_finds_a_viewer_and_opens_no_dialog(): void {
		$html = $this->markup( ProductViewer::MODE_SCROLL );

		$this->assertStringStartsWith( '<button type="button" class="arkid-catalogue-link__scroll" hidden="hidden">', $html );
		$this->assertStringNotContainsString( 'data-embed-url', $html );
		$this->assertFalse( has_action( 'wp_footer', array( $this->modal, 'render' ) ) );
	}

	public function test_what_the_caller_adds_to_the_outer_tag_is_merged_not_repeated(): void {
		$product = wc_get_product( $this->make_product_with_embed() );

		$html = $this->viewer()->render(
			$product,
			ProductViewer::MODE_BUTTON,
			'',
			static fn( array $extra ): string => IframeFactory::attribute_string( array_merge( $extra, array( 'id' => 'mine' ) ) )
		);

		preg_match( '/^<button[^>]*>/', $html, $tag );
		$this->assertSame( 1, substr_count( $tag[0] ?? '', 'class=' ), 'A tag with two class attributes ignores the second.' );
		$this->assertStringContainsString( 'id="mine"', $html );
	}

	public function test_an_unknown_mode_is_the_viewer_itself(): void {
		$product = wc_get_product( $this->make_product_with_embed() );

		$html = $this->viewer()->render( $product, 'carousel', '', $this->attributes() );

		$this->assertStringContainsString( '<iframe', $html );
	}

	/**
	 * The reviewers' blocker: the resolver does not ask for consent, so a viewer
	 * that went straight to it would load for a visitor who said no.
	 *
	 * @dataProvider provide_modes
	 */
	public function test_nothing_is_shown_without_the_consent_the_settings_ask_for( string $mode ): void {
		$this->require_consent();

		$this->assertFalse( function_exists( 'wp_has_consent' ), 'The WP Consent API is not part of this test site: asking for consent without it fails closed.' );
		$this->assertSame( '', $this->markup( $mode ) );
		$this->assertFalse( has_action( 'wp_footer', array( $this->modal, 'render' ) ), 'No dialog for a visitor who has not agreed.' );
		$this->assertFalse( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ), 'No script either.' );
	}

	/**
	 * WordPress.org's review: the viewer reports to ARkid how it is used, so a
	 * store that has not made a choice asks for consent. A fresh install, whose
	 * settings were never saved, shows a visitor without consent nothing.
	 *
	 * @dataProvider provide_modes
	 */
	public function test_a_store_that_never_saved_the_settings_asks_for_consent( string $mode ): void {
		remove_all_filters( 'option_' . Options::OPTION_KEY );
		remove_all_filters( 'default_option_' . Options::OPTION_KEY );
		delete_option( Options::OPTION_KEY );

		$this->assertSame( '', $this->markup( $mode ) );
		$this->assertFalse( has_action( 'wp_footer', array( $this->modal, 'render' ) ), 'No dialog for a visitor who has not agreed.' );
		$this->assertFalse( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ), 'No script either.' );
	}

	/**
	 * @dataProvider provide_modes
	 */
	public function test_it_is_shown_when_the_settings_do_not_ask_for_consent( string $mode ): void {
		update_option( Options::OPTION_KEY, array( 'require_consent' => 'no' ) );

		$this->assertNotSame( '', $this->markup( $mode ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_modes(): array {
		return array(
			'the viewer'    => array( ProductViewer::MODE_INLINE ),
			'a button'      => array( ProductViewer::MODE_BUTTON ),
			'scroll button' => array( ProductViewer::MODE_SCROLL ),
		);
	}

	public function test_a_product_without_a_viewer_shows_nothing(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		foreach ( ProductViewer::modes() as $mode ) {
			$this->assertSame( '', $this->markup( $mode, wc_get_product( $product_id ) ), $mode );
		}
	}

	public function test_a_product_whose_viewer_may_not_be_shown_shows_nothing(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', '', 'https://evil.example/e/abc-123' );

		foreach ( ProductViewer::modes() as $mode ) {
			$this->assertSame( '', $this->markup( $mode, wc_get_product( $product_id ) ), $mode );
		}
		$this->assertFalse( has_action( 'wp_footer', array( $this->modal, 'render' ) ) );
	}

	public function test_no_product_shows_nothing(): void {
		$this->assertSame( '', $this->viewer()->render( null, ProductViewer::MODE_INLINE, '', $this->attributes() ) );
	}

	public function test_a_draft_is_for_those_who_may_read_it_only(): void {
		$product_id = $this->make_product_with_embed();
		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_status' => 'draft',
			)
		);

		wp_set_current_user( 0 );
		$this->assertSame( '', $this->markup( ProductViewer::MODE_INLINE, wc_get_product( $product_id ) ), 'A visitor does not see an unpublished product.' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotSame( '', $this->markup( ProductViewer::MODE_INLINE, wc_get_product( $product_id ) ), 'Whoever edits it sees it, as in a preview.' );
	}

	public function test_a_product_behind_a_password_shows_nothing_until_the_password_is_given(): void {
		$product_id = $this->make_product_with_embed();
		wp_update_post(
			array(
				'ID'            => $product_id,
				'post_password' => 'secret',
			)
		);

		$this->assertSame( '', $this->markup( ProductViewer::MODE_INLINE, wc_get_product( $product_id ) ) );
	}

	/**
	 * A block in a template, or in a product loop on an archive, is on a page that
	 * `is_product()` does not know. Without the script and the list of hosts it is
	 * handed, a button there would do nothing.
	 */
	public function test_the_script_and_the_hosts_it_may_open_come_with_the_viewer_wherever_it_is(): void {
		$this->assertFalse( is_product() );
		$this->assertFalse( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ) );

		$this->markup( ProductViewer::MODE_BUTTON );

		$this->assertTrue( wp_script_is( self::STOREFRONT_HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( self::STOREFRONT_HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( '"allowedHosts":["catalogue.arkid.app"]', $this->storefront_data() );
	}

	public function test_the_script_is_localised_once_however_many_viewers_there_are(): void {
		$this->markup( ProductViewer::MODE_BUTTON );
		$this->markup( ProductViewer::MODE_SCROLL );
		$this->markup( ProductViewer::MODE_INLINE );

		$this->assertSame( 1, substr_count( $this->storefront_data(), 'var arkidCatalogueLinkStorefront' ) );
	}

	public function test_a_viewer_that_is_shown_is_remembered_and_a_scroll_button_is_not(): void {
		$product_id = $this->make_product_with_embed();
		$product    = wc_get_product( $product_id );
		$viewer     = $this->viewer();

		$viewer->render( $product, ProductViewer::MODE_SCROLL, '', $this->attributes() );
		$this->assertFalse( $this->placements->covers( $product_id ), 'A button to scroll to a viewer is no viewer.' );

		$viewer->render( $product, ProductViewer::MODE_BUTTON, '', $this->attributes() );
		$this->assertTrue( $this->placements->covers( $product_id ) );
	}

	public function test_the_product_being_displayed_is_found_without_a_product_given(): void {
		$product_id = $this->make_product_with_embed();
		$other      = $this->make_product_with_embed( 'zzz-999', '', 'https://catalogue.arkid.app/e/zzz-999' );

		$this->display( $other );
		$this->assertSame( $other, $this->viewer()->find_product()?->get_id() );
		$this->assertSame( $product_id, $this->viewer()->find_product( $product_id )?->get_id(), 'One that was named is that one.' );

		unset( $GLOBALS['product'] );
		$this->assertSame( $other, $this->viewer()->find_product()?->get_id(), 'The post being displayed, when no product was set up.' );
		$this->assertNull( $this->viewer()->find_product( 999999 ) );
	}

	public function test_the_outline_and_the_theme_button_are_a_setting(): void {
		update_option( Options::OPTION_KEY, array( 'button_style' => Options::BUTTON_STYLE_THEME ) );

		$this->assertStringContainsString( 'button alt wp-element-button', $this->markup( ProductViewer::MODE_BUTTON ) );
		$this->assertStringContainsString( 'button alt wp-element-button', $this->markup( ProductViewer::MODE_SCROLL ) );
		$this->assertStringNotContainsString( 'wp-element-button', $this->markup( ProductViewer::MODE_INLINE ) );
	}
}

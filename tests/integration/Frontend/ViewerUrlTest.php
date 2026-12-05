<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

/**
 * What the address of a viewer may be, with WordPress's own `esc_url_raw()` and
 * `wp_parse_url()` behind it.
 */
final class ViewerUrlTest extends TestCase {

	/**
	 * PHP reads the host of `https://evil.example\@catalogue.arkid.app/` after the
	 * `@`; a browser ends the authority at the backslash and loads `evil.example`.
	 * Every path that prints an address, the standalone button included, must
	 * leave nothing for the two to disagree about.
	 *
	 * @dataProvider provide_addresses_a_browser_reads_differently
	 */
	public function test_an_address_a_browser_reads_differently_is_never_printed( string $url ): void {
		$factory = new IframeFactory( new Options() );

		$this->assertSame( '', $factory->viewer_url( $url ) );
		$this->assertNull( $factory->text_trigger_attributes( $url, 'Chair' ) );
		$this->assertSame( '', $factory->build_iframe( $url, 'Chair' ) );
		$this->assertSame( '', $factory->build_image_trigger( $url, 'Chair', '' ) );
		$this->assertSame( '', $factory->build_noscript_link( $url, 'Chair' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_addresses_a_browser_reads_differently(): array {
		return array(
			'a backslash before an at sign' => array( 'https://evil.example\\@catalogue.arkid.app/embed/x' ),
			'a user name'                   => array( 'https://evil.example@catalogue.arkid.app/embed/x' ),
			'a user name and a password'    => array( 'https://user:secret@catalogue.arkid.app/embed/x' ),
		);
	}

	public function test_the_address_of_the_standalone_button_is_the_checked_one(): void {
		$factory    = new IframeFactory( new Options() );
		$attributes = $factory->text_trigger_attributes( 'https://catalogue.arkid.app/embed/x?a=1&b=2', 'Chair' );

		$this->assertIsArray( $attributes );
		$this->assertSame( 'https://catalogue.arkid.app/embed/x?a=1&b=2&source=woocommerce', $attributes['data-embed-url'] );
	}
}

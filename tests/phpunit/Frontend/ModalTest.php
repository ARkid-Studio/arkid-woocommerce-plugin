<?php
/**
 * The dialog the storefront opens a viewer in.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Frontend;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Frontend\Modal;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ModalTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\stubs(
			array(
				'esc_attr'   => static fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES ),
				'esc_attr_e' => static function ( string $s ): void {
					echo htmlspecialchars( $s, ENT_QUOTES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The stub of the escaper.
				},
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private static function html(): string {
		ob_start();
		( new Modal() )->render();

		return (string) ob_get_clean();
	}

	public function test_the_host_of_the_frame_carries_the_sandbox_of_the_viewer(): void {
		$this->assertStringContainsString( 'data-iframe-sandbox="' . IframeFactory::SANDBOX . '"', self::html() );
	}
}

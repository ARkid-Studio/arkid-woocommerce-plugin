<?php
/**
 * The notice every admin screen shows while no API key is saved.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\Notices;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class NoticesTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( Options::OPTION_KEY );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function notice(): string {
		$notices = new Notices( new Options() );

		return $this->render( array( $notices, 'maybe_render_missing_key_notice' ) );
	}

	public function test_a_screen_of_wordpress_is_told_to_add_the_key(): void {
		set_current_screen( 'dashboard' );

		$html = $this->notice();

		$this->assertStringContainsString( 'is enabled but no API key is set.', $html );
		$this->assertStringContainsString( 'Enter your API key', $html );
	}

	/**
	 * @dataProvider screens_that_say_it_themselves
	 */
	public function test_a_screen_that_says_it_itself_is_not_told_twice( string $screen ): void {
		set_current_screen( $screen );

		$this->assertSame( '', $this->notice() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function screens_that_say_it_themselves(): array {
		return array(
			'the settings'  => array( 'woocommerce_page_wc-settings' ),
			'the overview'  => array( 'woocommerce_page_arkid-overview' ),
			'the viewers'   => array( 'woocommerce_page_arkid-viewers' ),
		);
	}

	public function test_nothing_is_said_once_there_is_a_key_or_to_someone_who_cannot_fix_it(): void {
		set_current_screen( 'dashboard' );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'k' ) );
		$this->assertSame( '', $this->notice() );

		delete_option( Options::OPTION_KEY );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->notice() );
	}
}

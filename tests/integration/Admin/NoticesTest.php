<?php
/**
 * The notice that asks for the API key while none is saved.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\Notices;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class NoticesTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function notice(): string {
		$notices = new Notices( new ClientFactory( new ApiKey() ) );

		return $this->render( array( $notices, 'maybe_render_missing_key_notice' ) );
	}

	/**
	 * @dataProvider screens_that_ask_for_the_key
	 */
	public function test_the_screens_the_merchant_starts_on_are_told_to_add_the_key( string $screen ): void {
		set_current_screen( $screen );

		$html = $this->notice();

		$this->assertStringContainsString( 'is enabled but no API key is set.', $html );
		$this->assertStringContainsString( 'Enter your API key', $html );
		$this->assertStringContainsString( 'href="' . admin_url( 'options-connectors.php' ) . '"', $html, 'where the key is kept' );
	}

	public function test_someone_who_may_not_open_connectors_is_sent_to_the_page_that_says_who_can(): void {
		set_current_screen( 'plugins' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$html = $this->notice();

		$this->assertStringContainsString( 'is enabled but no API key is set.', $html );
		$this->assertStringNotContainsString( 'options-connectors.php', $html );
		$this->assertStringContainsString( 'section=arkid-catalogue-link', $html );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function screens_that_ask_for_the_key(): array {
		return array(
			'the plugins'       => array( 'plugins' ),
			'the products list' => array( 'edit-product' ),
		);
	}

	/**
	 * A notice that cannot be dismissed is on the screens that have to do with
	 * the plugin, and not on every one of wp-admin; the screens of ARkid and the
	 * edit screen of a product say it themselves.
	 *
	 * @dataProvider screens_that_do_not
	 */
	public function test_a_screen_that_has_nothing_to_do_with_the_plugin_is_left_alone( string $screen ): void {
		set_current_screen( $screen );

		$this->assertSame( '', $this->notice() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function screens_that_do_not(): array {
		return array(
			'the dashboard' => array( 'dashboard' ),
			'the posts'     => array( 'edit-post' ),
			'the settings'  => array( 'woocommerce_page_wc-settings' ),
			'the overview'  => array( 'woocommerce_page_arkid-overview' ),
			'the viewers'   => array( 'woocommerce_page_arkid-viewers' ),
			'a product'     => array( 'product' ),
		);
	}

	public function test_nothing_is_said_once_there_is_a_key_or_to_someone_who_cannot_fix_it(): void {
		set_current_screen( 'plugins' );
		$this->set_api_key( 'k' );
		$this->assertSame( '', $this->notice() );

		delete_option( ApiKey::SETTING );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->notice() );
	}
}

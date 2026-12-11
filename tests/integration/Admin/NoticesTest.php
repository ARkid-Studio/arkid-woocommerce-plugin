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
		unset( $_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER'] );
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
	 * The notice is on the screens that have to do with the plugin, and not on
	 * every one of wp-admin; the screens of ARkid and the edit screen of a product
	 * say it themselves.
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

	// ---- Dismissing it ------------------------------------------------------------

	/**
	 * WordPress.org: a notice is limited in scope and can be dismissed. The link
	 * goes to `admin-post.php` with a nonce of the person it is shown to.
	 */
	public function test_the_notice_offers_to_be_dismissed_with_a_nonce(): void {
		set_current_screen( 'plugins' );

		$html = html_entity_decode( $this->notice(), ENT_QUOTES );

		$this->assertStringContainsString( "Don't show this again", $html );
		$this->assertStringContainsString( admin_url( 'admin-post.php?action=' . Notices::DISMISS_ACTION . '&_wpnonce=' ), $html );
		$this->assertMatchesRegularExpression( '/_wpnonce=([0-9a-f]{10})"/', $html );
		preg_match( '/_wpnonce=([0-9a-f]{10})"/', $html, $nonce );
		$this->assertSame( 1, wp_verify_nonce( $nonce[1], Notices::DISMISS_ACTION ) );
	}

	public function test_a_dismissed_notice_stays_away_for_that_person_only(): void {
		set_current_screen( 'plugins' );
		$_REQUEST['_wpnonce']    = wp_create_nonce( Notices::DISMISS_ACTION );
		$_SERVER['HTTP_REFERER'] = admin_url( 'edit.php?post_type=product' );

		$back = ( new Notices( new ClientFactory( new ApiKey() ) ) )->dismiss();

		$this->assertSame( admin_url( 'edit.php?post_type=product' ), $back, 'back to the screen it was on' );
		$this->assertSame( '', $this->notice() );
		set_current_screen( 'edit-product' );
		$this->assertSame( '', $this->notice() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'plugins' );
		$this->assertStringContainsString( 'is enabled but no API key is set.', $this->notice(), 'someone else still sees it' );
	}

	/**
	 * Without the nonce of the link, another page could make a browser dismiss
	 * the notice: the request ends and nothing is stored.
	 */
	public function test_it_is_not_dismissed_without_the_nonce(): void {
		$_REQUEST['_wpnonce'] = 'not-a-nonce';

		try {
			( new Notices( new ClientFactory( new ApiKey() ) ) )->dismiss();
			$this->fail( 'A request without the nonce must end.' );
		} catch ( \WPDieException $e ) {
			$this->assertFalse( Notices::is_dismissed() );
		}
	}

	public function test_it_is_not_dismissed_by_someone_it_is_not_shown_to(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Notices::DISMISS_ACTION );

		try {
			( new Notices( new ClientFactory( new ApiKey() ) ) )->dismiss();
			$this->fail( 'Someone who may not manage the shop must not get past the check.' );
		} catch ( \WPDieException $e ) {
			$this->assertFalse( Notices::is_dismissed() );
		}
	}

	public function test_the_dismissal_is_registered_for_admin_post_only(): void {
		$notices = new Notices( new ClientFactory( new ApiKey() ) );
		$notices->register();

		$this->assertSame( 10, has_action( 'admin_post_' . Notices::DISMISS_ACTION, array( $notices, 'handle_dismiss' ) ) );
		$this->assertFalse( has_action( 'admin_post_nopriv_' . Notices::DISMISS_ACTION ), 'never for someone who is not logged in' );
	}
}

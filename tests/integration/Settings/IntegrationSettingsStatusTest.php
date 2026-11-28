<?php
/**
 * The settings tab: the state of the connection, the three steps, what saving a
 * key says, and what is never saved.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Settings;

use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class IntegrationSettingsStatusTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::forget_messages();
	}

	public function tear_down(): void {
		delete_option( Options::OPTION_KEY );
		$_POST = array();
		self::forget_messages();
		parent::tear_down();
	}

	/**
	 * WooCommerce keeps what a save says in two static lists.
	 */
	private static function forget_messages(): void {
		foreach ( array( 'messages', 'errors' ) as $list ) {
			$property = new \ReflectionProperty( \WC_Admin_Settings::class, $list );
			$property->setAccessible( true );
			$property->setValue( null, array() );
		}
	}

	private function settings_html(): string {
		$settings = new IntegrationSettings();

		return $this->render( array( $settings, 'admin_options' ) );
	}

	/**
	 * @return array<int, string>
	 */
	private function calls_to( string $path ): array {
		return array_values( array_filter( $this->http_calls, static fn( string $url ): bool => str_contains( $url, $path ) ) );
	}

	public function test_without_a_key_it_says_not_connected_and_asks_nothing(): void {
		$html = $this->settings_html();

		$this->assertSame( array(), $this->http_calls );
		$this->assertStringContainsString( 'data-status="missing"', $html );
		$this->assertStringContainsString( '>Not connected<', $html );
		$this->assertStringContainsString( 'Enter your API key below and save to load your viewers.', $html );
	}

	public function test_a_key_arkid_accepts_is_connected_and_counts_the_viewers(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'a' ), $this->embed_payload( 'b' ), $this->embed_payload( 'c' ) ) ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="connected"', $html );
		$this->assertStringContainsString( '>Connected<', $html );
		$this->assertStringContainsString( '3 viewers in your ARkid account.', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__badge--ok', $html );
	}

	public function test_one_viewer_is_not_viewers(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'a' ) ) ) );

		$this->assertStringContainsString( '1 viewer in your ARkid account.', $this->settings_html() );
	}

	public function test_a_key_arkid_rejects_says_so(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'bad-key' ) );
		$this->stub_http_status( '/api/ecom/embed', 403 );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="rejected"', $html );
		$this->assertStringContainsString( '>API key rejected<', $html );
		$this->assertStringContainsString( 'ARkid did not accept this key. Check that you copied all of it.', $html );
	}

	public function test_an_arkid_that_does_not_answer_says_why_and_is_not_blamed_on_the_key(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http_status( '/api/ecom/embed', 503 );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="unreachable"', $html );
		$this->assertStringContainsString( '>Not reachable<', $html );
		$this->assertStringContainsString( 'Could not reach the ARkid API: Unexpected ARkid API status 503.', $html );
		$this->assertStringNotContainsString( 'did not accept this key', $html );
	}

	public function test_an_answer_that_cannot_be_read_does_not_take_the_page_down(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => 'not a list' ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'name="woocommerce_arkid-catalogue-link_api_key"', $html, 'the key can still be fixed' );
		$this->assertStringContainsString( 'data-status="connected"', $html, 'a list with nothing in it' );
	}

	public function test_the_state_is_asked_once_however_many_fields_show_it(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$this->settings_html();

		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ), 'the status and the steps share one answer' );
	}

	public function test_the_ways_to_get_a_key_and_to_ask_for_help_are_there_whatever_the_state(): void {
		$html = $this->settings_html();

		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/settings/developer"', $html );
		$this->assertStringContainsString( 'href="mailto:support@arkid.app"', $html );
		$this->assertStringContainsString( '(opens in a new tab)', $html );
	}

	public function test_the_row_does_not_borrow_the_classes_of_woocommerces_own_messages(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$html = $this->settings_html();

		$this->assertStringNotContainsString( 'notice-success', $html );
		$this->assertStringNotContainsString( 'class="updated', $html, 'a save is confirmed by one message, not two' );
	}

	public function test_the_status_and_the_steps_come_before_the_key_and_the_settings_after(): void {
		$html = $this->settings_html();

		$status = (int) strpos( $html, 'arkid-catalogue-link__connection' );
		$steps  = (int) strpos( $html, 'arkid-catalogue-link__setup' );
		$key    = (int) strpos( $html, 'woocommerce_arkid-catalogue-link_api_key' );
		$place  = (int) strpos( $html, 'id="woocommerce_arkid-catalogue-link_default_position"' );

		$this->assertGreaterThan( 0, $status );
		$this->assertLessThan( $steps, $status );
		$this->assertLessThan( $key, $steps );
		$this->assertLessThan( $place, $key );
	}

	public function test_the_steps_say_what_is_done_on_this_page(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key', 'default_position' => 'above_product' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'abc-123' ) ) ) );
		$this->make_product_with_embed( 'abc-123' );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'Set up ARkid', $html );
		$this->assertSame( 3, substr_count( $html, 'arkid-catalogue-link__badge--ok">Done<' ) );
		$this->assertStringContainsString( 'Viewers appear: Above product.', $html );
		$this->assertStringContainsString( '1 product shows a viewer.', $html );
		$this->assertStringContainsString( 'href="#woocommerce_arkid-catalogue-link_default_position"', $html, 'the field is on this page' );
	}

	public function test_an_account_without_viewers_is_told_where_to_make_one(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$this->assertStringContainsString( 'Your ARkid account has no viewers yet.', $this->settings_html() );
	}

	public function test_a_product_whose_viewer_the_account_does_not_list_is_not_counted_as_showing_one(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'good-key' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'other' ) ) ) );
		$this->make_product_with_embed( 'abc-123' );

		$this->assertStringContainsString( '0 products show a viewer.', $this->settings_html() );
	}

	// What saving does.

	public function test_the_two_rows_that_only_show_something_are_not_saved_as_settings(): void {
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => 'k',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
			'woocommerce_arkid-catalogue-link_arkid_status'     => 'forged',
			'woocommerce_arkid-catalogue-link_arkid_steps'      => 'forged',
		);

		$integration->process_admin_options();

		$saved = get_option( Options::OPTION_KEY );
		$this->assertIsArray( $saved );
		$this->assertSame( 'k', $saved['api_key'] );
		$this->assertArrayNotHasKey( 'arkid_status', $saved );
		$this->assertArrayNotHasKey( 'arkid_steps', $saved );
	}

	public function test_a_saved_key_is_asked_about_once_and_the_page_that_follows_reuses_the_answer(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'OLD-KEY' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'a' ) ) ) );
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => 'NEW-KEY',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();
		$integration->on_settings_saved();
		$html = $this->render( array( $integration, 'admin_options' ) );

		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ), 'the probe and the status are one question' );
		$this->assertStringContainsString( 'data-status="connected"', $html );
		$this->assertStringContainsString( '1 viewer in your ARkid account.', $html );
		$this->assertStringContainsString( 'connected successfully', $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) ) );
	}

	public function test_a_new_key_that_is_rejected_is_an_error_and_the_status_agrees(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'OLD-KEY' ) );
		$this->stub_http_status( '/api/ecom/embed', 403 );
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => 'NEW-KEY',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();
		$integration->on_settings_saved();

		$this->assertStringContainsString( 'the API key was rejected', $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) ) );
		$this->assertStringContainsString( 'data-status="rejected"', $this->render( array( $integration, 'admin_options' ) ) );
		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ) );
	}

	public function test_a_new_key_that_cannot_be_checked_is_saved_anyway_and_says_why(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'OLD-KEY' ) );
		$this->stub_http_status( '/api/ecom/embed', 503 );
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => 'NEW-KEY',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();
		$integration->on_settings_saved();

		$this->assertSame( 'NEW-KEY', ( new Options() )->api_key() );
		$this->assertStringContainsString( 'The key was saved anyway.', $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) ) );
	}

	/**
	 * Clearing the key used to be silent: the page said the settings were saved
	 * and nothing said that the viewers could no longer be loaded.
	 */
	public function test_clearing_the_key_says_what_it_means(): void {
		// Another test may have queued the sweep; what matters is that this save does not.
		as_unschedule_all_actions( \Arkid\CatalogueLink\Cron\RefreshEmbeds::HOOK_SWEEP );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'OLD-KEY' ) );
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => '',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();
		$integration->on_settings_saved();

		$message = $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) );
		$this->assertStringContainsString( 'the API key was removed', $message );
		$this->assertStringContainsString( 'Product pages keep showing the viewers that were synced before.', $message );
		$this->assertSame( array(), $this->http_calls, 'nothing to ask with no key' );
		$this->assertFalse(
			(bool) as_has_scheduled_action( \Arkid\CatalogueLink\Cron\RefreshEmbeds::HOOK_SWEEP, array( 'after_id' => 0 ), \Arkid\CatalogueLink\Cron\RefreshEmbeds::GROUP ),
			'there is nothing to re-sync from'
		);
		$this->assertStringContainsString( 'data-status="missing"', $this->render( array( $integration, 'admin_options' ) ) );
	}

	public function test_saving_with_no_key_and_no_key_before_says_nothing_about_a_key(): void {
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => '',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();
		$integration->on_settings_saved();

		$this->assertSame( '', $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) ) );
	}
}
